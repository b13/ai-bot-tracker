<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\EventListener;

use B13\AiBotTracker\Storage\AggregatingAiBotStorage;
use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use Doctrine\DBAL\ParameterType;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;
use TYPO3\CMS\Fluid\View\TemplatePaths;

#[AsEventListener(
    identifier: 'ai-bot-tracker/backend/page-module-statistics',
)]
final class PageModuleStatisticsListener
{
    private const BAR_HEIGHT = 24;

    public function __construct(
        private readonly AggregatingAiBotStorage $storage,
        private readonly ConnectionPool $connectionPool,
        private readonly ViewFactoryInterface $viewFactory,
        private readonly Context $context,
    ) {}

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        if (!$this->isVisibleToCurrentUser($event->getRequest())) {
            return;
        }

        $id = (int)($event->getRequest()->getQueryParams()['id'] ?? 0);
        if ($id <= 0) {
            return;
        }

        $pageRecord = BackendUtility::getRecord('pages', $id);
        if (!$pageRecord) {
            return;
        }

        $pageIds = $this->getPageIdsForAllLanguages($id);
        $totalHits = 0;
        foreach ($pageIds as $pageId) {
            $totalHits += $this->storage->getViewsForPage($pageId);
        }

        if ($totalHits === 0) {
            return;
        }

        $topBots = $this->getTopBots($pageIds, 5, 7);
        $last7Days = $this->getDailyHits($pageIds, 7);

        $view = $this->viewFactory->create(new ViewFactoryData());
        if (!$view instanceof FluidViewAdapter) {
            return;
        }
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths(['EXT:ai_bot_tracker/Resources/Private/Templates/PageModule']);
        $view->getRenderingContext()->setTemplatePaths($templatePaths);
        $view->assignMultiple([
            'totalHits' => $totalHits,
            'periodHits' => array_sum(array_column($last7Days, 'hits')),
            'topBots' => $topBots,
            'last7Days' => $this->addBarHeights($last7Days, self::BAR_HEIGHT),
            'barHeight' => self::BAR_HEIGHT,
        ]);

        $event->addHeaderContent($view->render('Header'));
    }

    /**
     * Gate the widget by BE user role + site setting. Admins always see it.
     * Defaults preserve backwards compatibility: every non-admin sees it.
     */
    private function isVisibleToCurrentUser(ServerRequestInterface $request): bool
    {
        $userAspect = $this->context->getAspect('backend.user');
        if (!$userAspect instanceof UserAspect || !$userAspect->isLoggedIn()) {
            return false;
        }
        if ($userAspect->isAdmin()) {
            return true;
        }

        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            // No site context (rare in the Page module) — fall back to hidden.
            return false;
        }
        $settings = $site->getSettings();

        if ((bool)$settings->get('ai_bot_tracker.pageModuleStatistics.visibleForAdminsOnly', false)) {
            return false;
        }

        $visibleForGroups = (string)$settings->get('ai_bot_tracker.pageModuleStatistics.visibleForGroups', '');
        if ($visibleForGroups === '') {
            return true;
        }

        $allowedGroupIds = array_filter(array_map(
            'intval',
            array_map('trim', explode(',', $visibleForGroups))
        ));
        if ($allowedGroupIds === []) {
            return true;
        }

        return array_intersect($allowedGroupIds, $userAspect->getGroupIds()) !== [];
    }

    /**
     * @return int[] All page UIDs (default + translations)
     */
    private function getPageIdsForAllLanguages(int $pageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $rows = $queryBuilder->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageId, ParameterType::INTEGER)),
                    $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($pageId, ParameterType::INTEGER)),
                )
            )->executeQuery()->fetchFirstColumn();

        return array_map('intval', $rows);
    }

    /**
     * The bot breakdown exists per page in the raw table only, so it is
     * limited to the same period as the daily table next to it.
     *
     * @return array<array{bot_name: string, bot_type: string, hits: int}>
     */
    private function getTopBots(array $pageIds, int $limit, int $days): array
    {
        if ($pageIds === []) {
            return [];
        }

        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $placeholders = implode(',', array_fill(0, count($pageIds), '?'));

        $sql = 'SELECT bot_name, bot_type, COUNT(*) AS hits'
            . ' FROM ' . AiBotDatabaseStorage::TABLE_NAME
            . ' WHERE page IN (' . $placeholders . ') AND timestamp >= ?'
            . ' GROUP BY bot_name, bot_type'
            . ' ORDER BY hits DESC'
            . ' LIMIT ' . $limit;

        $params = [...$pageIds, $this->periodStart($days)->getTimestamp()];

        return $connection->executeQuery($sql, $params, $this->integerTypes($params))->fetchAllAssociative();
    }

    /**
     * Reads the raw table and the hourly table, so the days stay complete
     * when the aggregation has already moved rows out of the raw table.
     *
     * @return array<array{date: int, hits: int}>
     */
    private function getDailyHits(array $pageIds, int $days): array
    {
        if ($pageIds === []) {
            return [];
        }

        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $placeholders = implode(',', array_fill(0, count($pageIds), '?'));
        $start = $this->periodStart($days);
        $params = [...$pageIds, $start->getTimestamp()];
        $types = $this->integerTypes($params);

        // Grouped by day in PHP: database date functions differ between
        // platforms and would use the database time zone, not PHP's.
        $rows = [
            ...$connection->executeQuery(
                'SELECT timestamp AS time, 1 AS hits FROM ' . AiBotDatabaseStorage::TABLE_NAME
                . ' WHERE page IN (' . $placeholders . ') AND timestamp >= ?',
                $params,
                $types
            )->fetchAllAssociative(),
            ...$connection->executeQuery(
                'SELECT hour AS time, hits FROM ' . AiBotDatabaseStorage::TABLE_HOURLY
                . ' WHERE page IN (' . $placeholders . ') AND hour >= ?',
                $params,
                $types
            )->fetchAllAssociative(),
        ];

        $timeZone = $start->getTimezone();
        $hitsByDate = [];
        foreach ($rows as $row) {
            $date = (new \DateTimeImmutable('@' . (int)$row['time']))->setTimezone($timeZone)->format('Y-m-d');
            $hitsByDate[$date] = ($hitsByDate[$date] ?? 0) + (int)$row['hits'];
        }

        // Fill in missing days with zero (including today)
        $result = [];
        $end = new \DateTimeImmutable('today', $timeZone);
        for ($current = $start; $current <= $end; $current = $current->modify('+1 day')) {
            $result[] = [
                'date' => $current->getTimestamp(),
                'hits' => $hitsByDate[$current->format('Y-m-d')] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * @param array<array{date: int, hits: int}> $days
     * @return array<array{date: int, hits: int, height: int, x: int, y: int}>
     */
    private function addBarHeights(array $days, int $maxHeight): array
    {
        $max = max([1, ...array_column($days, 'hits')]);
        foreach ($days as $index => $day) {
            $height = $day['hits'] > 0 ? max(2, (int)round($day['hits'] / $max * $maxHeight)) : 1;
            $days[$index] += ['height' => $height, 'y' => $maxHeight - $height, 'x' => $index * 14];
        }
        return $days;
    }

    /**
     * Every placeholder here is an integer column. Without types, Doctrine
     * binds strings, which PostgreSQL rejects in integer comparisons.
     *
     * @param list<int> $params
     * @return list<ParameterType>
     */
    private function integerTypes(array $params): array
    {
        return array_fill(0, count($params), ParameterType::INTEGER);
    }

    /**
     * Midnight of the first day of a period of $days days that ends today.
     */
    private function periodStart(int $days): \DateTimeImmutable
    {
        $daysBack = max(0, $days - 1);
        return new \DateTimeImmutable("-{$daysBack} days midnight", new \DateTimeZone(date_default_timezone_get()));
    }
}
