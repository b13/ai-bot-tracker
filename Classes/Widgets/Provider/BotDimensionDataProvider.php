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
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Dashboard\WidgetApi;

class BotDimensionDataProvider
{
    private const ALLOWED_DIMENSIONS = ['bot_name', 'bot_type', 'country', 'language', 'format', 'cdn'];

    /** @var array<int, list<int>> */
    private array $pageIdCache = [];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @return array{labels: list<string>, datasets: list<array{data: list<int>, backgroundColor: list<string>}>}
     */
    public function getChartData(string $dimension, int $days, ?int $rootPageId = null): array
    {
        $start = new \DateTimeImmutable('-' . $days . ' days 00:00:00');
        $totals = $this->getTotals($dimension, $start->getTimestamp(), null, $rootPageId);

        arsort($totals);

        // Cap at top 10
        $labels = [];
        $data = [];
        $i = 0;
        $otherHits = 0;
        foreach ($totals as $value => $hits) {
            if ($i < 10) {
                $labels[] = (string)$value;
                $data[] = $hits;
            } else {
                $otherHits += $hits;
            }
            $i++;
        }
        if ($otherHits > 0) {
            $labels[] = 'Other';
            $data[] = $otherHits;
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'backgroundColor' => WidgetApi::getDefaultChartColors(),
                ],
            ],
        ];
    }

    /**
     * Sums the hits per value of one dimension over the raw table and all
     * aggregation levels. Empty values are left out. Aggregated rows are
     * matched by the start of their hour, day or month.
     *
     * @return array<string, int> Hits by dimension value
     */
    public function getTotals(string $dimension, int $startTs, ?int $endTs = null, ?int $rootPageId = null): array
    {
        if (!in_array($dimension, self::ALLOWED_DIMENSIONS, true)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid dimension "%s". Allowed: %s', $dimension, implode(', ', self::ALLOWED_DIMENSIONS)),
                1740000000
            );
        }

        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);

        $quotedDimension = $connection->quoteIdentifier($dimension);
        $rawSql = 'SELECT ' . $quotedDimension . ' AS dim_value, COUNT(*) AS hits'
            . ' FROM ' . AiBotDatabaseStorage::TABLE_NAME
            . ' WHERE timestamp >= ? AND ' . $quotedDimension . ' != \'\'';
        $rawParams = [$startTs];
        $rawTypes = [ParameterType::INTEGER];

        if ($endTs !== null) {
            $rawSql .= ' AND timestamp < ?';
            $rawParams[] = $endTs;
            $rawTypes[] = ParameterType::INTEGER;
        }

        if ($rootPageId !== null) {
            $pageIds = $this->getPageIdsInRootline($rootPageId);
            if ($pageIds === []) {
                $pageIds = [0];
            }
            $rawSql .= ' AND page IN (' . implode(',', array_map('intval', $pageIds)) . ')';
        }

        $rawSql .= ' GROUP BY dim_value';
        $rawResults = $connection->executeQuery($rawSql, $rawParams, $rawTypes)->fetchAllAssociative();

        $totals = [];
        foreach ($rawResults as $row) {
            $totals[(string)$row['dim_value']] = ($totals[(string)$row['dim_value']] ?? 0) + (int)$row['hits'];
        }

        $statsTables = [
            AiBotDatabaseStorage::TABLE_HOURLY_STATS => 'hour',
            AiBotDatabaseStorage::TABLE_DAILY_STATS => 'day',
            AiBotDatabaseStorage::TABLE_MONTHLY_STATS => 'month',
        ];

        foreach ($statsTables as $table => $timeField) {
            $sql = 'SELECT value, SUM(hits) AS total_hits'
                . ' FROM ' . $table
                . ' WHERE dimension = ? AND ' . $timeField . ' >= ?';
            $params = [$dimension, $startTs];
            $types = [ParameterType::STRING, ParameterType::INTEGER];

            if ($endTs !== null) {
                $sql .= ' AND ' . $timeField . ' < ?';
                $params[] = $endTs;
                $types[] = ParameterType::INTEGER;
            }

            if ($rootPageId !== null) {
                $sql .= ' AND site_root = ?';
                $params[] = $rootPageId;
                $types[] = ParameterType::INTEGER;
            }

            $sql .= ' GROUP BY value';
            $results = $connection->executeQuery($sql, $params, $types)->fetchAllAssociative();

            foreach ($results as $row) {
                $totals[(string)$row['value']] = ($totals[(string)$row['value']] ?? 0) + (int)$row['total_hits'];
            }
        }

        return $totals;
    }

    protected function getPageIdsInRootline(int $rootPageId): array
    {
        if (isset($this->pageIdCache[$rootPageId])) {
            return $this->pageIdCache[$rootPageId];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $allPages = $queryBuilder
            ->select('uid', 'pid', 'l10n_parent')
            ->from('pages')
            ->executeQuery()
            ->fetchAllAssociative();

        $defaultLangPageIds = [$rootPageId];
        $this->collectChildPageIds($allPages, $rootPageId, $defaultLangPageIds);

        $allPageIds = $defaultLangPageIds;
        foreach ($allPages as $page) {
            if ((int)$page['l10n_parent'] > 0 && in_array((int)$page['l10n_parent'], $defaultLangPageIds, true)) {
                $allPageIds[] = (int)$page['uid'];
            }
        }

        $this->pageIdCache[$rootPageId] = $allPageIds;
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
}
