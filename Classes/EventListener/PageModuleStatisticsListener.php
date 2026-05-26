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
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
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
    public function __construct(
        private readonly AggregatingAiBotStorage $storage,
        private readonly ConnectionPool $connectionPool,
        private readonly ViewFactoryInterface $viewFactory,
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

        $topBots = $this->getTopBots($pageIds, 5);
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
            'topBots' => $topBots,
            'last7Days' => $last7Days,
        ]);

        $event->addHeaderContent($view->render('Header'));
    }

    /**
     * Gate the widget by BE user role + site setting. Admins always see it.
     * Defaults preserve backwards compatibility: every non-admin sees it.
     */
    private function isVisibleToCurrentUser(ServerRequestInterface $request): bool
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        if (!$beUser instanceof BackendUserAuthentication) {
            return false;
        }
        if ($beUser->isAdmin()) {
            return true;
        }

        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            // No site context (rare in the Page module) — fall back to visible.
            return true;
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

        $userGroupIds = array_map(
            static fn(array $group): int => (int)($group['uid'] ?? 0),
            $beUser->userGroups ?? []
        );

        return array_intersect($allowedGroupIds, $userGroupIds) !== [];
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
     * @return array<array{bot_name: string, bot_type: string, hits: int}>
     */
    private function getTopBots(array $pageIds, int $limit): array
    {
        if ($pageIds === []) {
            return [];
        }

        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $placeholders = implode(',', array_fill(0, count($pageIds), '?'));

        // Query raw table for bot breakdown (aggregated tables don't have bot_name per page)
        $sql = 'SELECT bot_name, bot_type, COUNT(*) AS hits'
            . ' FROM ' . AiBotDatabaseStorage::TABLE_NAME
            . ' WHERE page IN (' . $placeholders . ')'
            . ' GROUP BY bot_name, bot_type'
            . ' ORDER BY hits DESC'
            . ' LIMIT ' . $limit;

        return $connection->executeQuery($sql, $pageIds)->fetchAllAssociative();
    }

    /**
     * @return array<array{date: string, hits: int}>
     */
    private function getDailyHits(array $pageIds, int $days): array
    {
        if ($pageIds === []) {
            return [];
        }

        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $placeholders = implode(',', array_fill(0, count($pageIds), '?'));
        $startTs = strtotime("-{$days} days midnight");

        $sql = 'SELECT DATE(FROM_UNIXTIME(timestamp)) AS date, COUNT(*) AS hits'
            . ' FROM ' . AiBotDatabaseStorage::TABLE_NAME
            . ' WHERE page IN (' . $placeholders . ') AND timestamp >= ?'
            . ' GROUP BY date'
            . ' ORDER BY date ASC';

        $params = [...$pageIds, $startTs];
        $rows = $connection->executeQuery($sql, $params)->fetchAllAssociative();

        // Fill in missing days with zero (including today)
        $result = [];
        $tz = new \DateTimeZone(date_default_timezone_get());
        $current = (new \DateTimeImmutable("-{$days} days midnight", $tz));
        $end = new \DateTimeImmutable('today', $tz);
        $hitsByDate = [];
        foreach ($rows as $row) {
            $hitsByDate[$row['date']] = (int)$row['hits'];
        }
        while ($current <= $end) {
            $dateStr = $current->format('Y-m-d');
            $result[] = [
                'date' => $current->format('M j'),
                'hits' => $hitsByDate[$dateStr] ?? 0,
            ];
            $current = $current->modify('+1 day');
        }

        return $result;
    }
}
