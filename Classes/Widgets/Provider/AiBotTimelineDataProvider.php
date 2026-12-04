<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Widgets\Provider;

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Localization\DateFormatter;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\WidgetApi;

class AiBotTimelineDataProvider
{
    private ?Locale $locale = null;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function getChartData(int $days = 30, ?int $rootPageId = null): array
    {
        $labels = [];
        $dateFormatter = new DateFormatter();

        $date = new \DateTimeImmutable('today 00:00');
        $period = new \DatePeriod(
            $date->modify('-' . $days . ' days'),
            new \DateInterval('P1D'),
            $date,
            \DatePeriod::EXCLUDE_START_DATE | \DatePeriod::INCLUDE_END_DATE
        );

        $pageIds = null;
        if ($rootPageId !== null) {
            $pageIds = $this->getPageIdsInRootline($rootPageId);
        }

        $dataPerDay = [];
        foreach ($period as $periodDate) {
            if ($days <= 7) {
                $labels[] = $dateFormatter->format($periodDate, 'E', $this->getLocale());
            } elseif ($days <= 31) {
                $labels[] = $dateFormatter->format($periodDate, 'd', $this->getLocale());
            } else {
                $labels[] = $dateFormatter->format($periodDate, 'd M', $this->getLocale());
            }

            $start = $periodDate;
            $end = $periodDate->modify('+1 day');
            $dataPerDay[] = $this->getHitsForPeriod($start, $end, $pageIds);
        }

        $colors = WidgetApi::getDefaultChartColors();

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'AI Bot Hits',
                    'backgroundColor' => $colors[0],
                    'data' => $dataPerDay,
                ],
            ],
        ];
    }

    private function getHitsForPeriod(\DateTimeInterface $start, \DateTimeInterface $end, ?array $pageIds): int
    {
        $startTs = $start->getTimestamp();
        $endTs = $end->getTimestamp();

        $tables = [
            ['table' => AiBotDatabaseStorage::TABLE_NAME, 'field' => 'timestamp', 'sum' => false],
            ['table' => AiBotDatabaseStorage::TABLE_HOURLY, 'field' => 'hour', 'sum' => true],
            ['table' => AiBotDatabaseStorage::TABLE_DAILY, 'field' => 'day', 'sum' => true],
            ['table' => AiBotDatabaseStorage::TABLE_MONTHLY, 'field' => 'month', 'sum' => true],
        ];

        $totalHits = 0;

        foreach ($tables as $tableConfig) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($tableConfig['table']);

            if ($tableConfig['sum']) {
                $queryBuilder->addSelectLiteral('COALESCE(SUM(hits), 0) AS views');
            } else {
                $queryBuilder->count('*');
            }

            $queryBuilder
                ->from($tableConfig['table'])
                ->where(
                    $queryBuilder->expr()->gte($tableConfig['field'], $queryBuilder->createNamedParameter($startTs, ParameterType::INTEGER)),
                    $queryBuilder->expr()->lt($tableConfig['field'], $queryBuilder->createNamedParameter($endTs, ParameterType::INTEGER))
                );

            if ($pageIds !== null && count($pageIds) > 0) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER))
                );
            }

            $totalHits += (int)$queryBuilder->executeQuery()->fetchOne();
        }

        return $totalHits;
    }

    protected function getPageIdsInRootline(int $rootPageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));

        $allPages = $queryBuilder
            ->select('uid', 'pid', 'l10n_parent')
            ->from('pages')
            ->executeQuery()
            ->fetchAllAssociative();

        $defaultLangPageIds = [$rootPageId];
        $this->collectChildPageIds($allPages, $rootPageId, $defaultLangPageIds);

        $allPageIds = $defaultLangPageIds;
        foreach ($allPages as $page) {
            $l10nParent = (int)$page['l10n_parent'];
            if ($l10nParent > 0 && in_array($l10nParent, $defaultLangPageIds, true)) {
                $allPageIds[] = (int)$page['uid'];
            }
        }

        return $allPageIds;
    }

    protected function collectChildPageIds(array $allPages, int $parentId, array &$pageIds): void
    {
        foreach ($allPages as $page) {
            if ((int)$page['pid'] === $parentId && (int)$page['l10n_parent'] === 0) {
                $pageIds[] = (int)$page['uid'];
                $this->collectChildPageIds($allPages, (int)$page['uid'], $pageIds);
            }
        }
    }

    /**
     * The locale of the logged-in backend user, resolved on first use. The
     * provider is also built without a backend user (CLI, tests), where the
     * default locale is used.
     */
    private function getLocale(): Locale
    {
        if ($this->locale === null) {
            $language = $GLOBALS['BE_USER']->user['lang'] ?? '';
            $this->locale = is_string($language) && $language !== ''
                ? GeneralUtility::makeInstance(Locales::class)->createLocale($language)
                : new Locale();
        }
        return $this->locale;
    }
}
