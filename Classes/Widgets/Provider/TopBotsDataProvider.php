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

class TopBotsDataProvider
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @return list<array{name: string, type: string, hits: int, trend: array{direction: string, percent: ?float, isNew: bool}}>
     */
    public function getTopBots(int $days = 30, int $limit = 10, ?int $rootPageId = null): array
    {
        $currentStart = new \DateTimeImmutable('-' . $days . ' days 00:00:00');
        $currentEnd = new \DateTimeImmutable('now');
        $previousStart = new \DateTimeImmutable('-' . ($days * 2) . ' days 00:00:00');
        $previousEnd = $currentStart;

        $currentBots = $this->getBotHits($currentStart, $currentEnd, $rootPageId);
        $previousBots = $this->getBotHits($previousStart, $previousEnd, $rootPageId);

        // Sort by hits descending. arsort() would compare the row arrays
        // and order them by name instead.
        uasort($currentBots, static fn(array $a, array $b): int => $b['hits'] <=> $a['hits']);

        $result = [];
        $i = 0;
        foreach ($currentBots as $botKey => $data) {
            if ($i >= $limit) {
                break;
            }

            $currentHits = $data['hits'];
            $previousHits = $previousBots[$botKey]['hits'] ?? 0;

            $result[] = [
                'name' => $data['name'],
                'type' => $data['type'],
                'hits' => $currentHits,
                'trend' => $this->calculateTrend($currentHits, $previousHits),
            ];
            $i++;
        }

        return $result;
    }

    /**
     * @return array<string, array{name: string, type: string, hits: int}>
     */
    private function getBotHits(\DateTimeInterface $start, \DateTimeInterface $end, ?int $rootPageId): array
    {
        $startTs = $start->getTimestamp();
        $endTs = $end->getTimestamp();
        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);

        $bots = [];

        // Raw table
        $sql = 'SELECT bot_name, bot_type, COUNT(*) AS hits FROM ' . AiBotDatabaseStorage::TABLE_NAME
            . ' WHERE timestamp >= ? AND timestamp <= ?';
        $params = [$startTs, $endTs];
        $types = [ParameterType::INTEGER, ParameterType::INTEGER];

        if ($rootPageId !== null) {
            $pageIds = $this->getPageIdsInRootline($rootPageId);
            if ($pageIds === []) {
                $pageIds = [0];
            }
            $sql .= ' AND page IN (' . implode(',', array_map('intval', $pageIds)) . ')';
        }

        $sql .= ' GROUP BY bot_name, bot_type';
        $results = $connection->executeQuery($sql, $params, $types)->fetchAllAssociative();

        foreach ($results as $row) {
            $key = $row['bot_name'];
            if (!isset($bots[$key])) {
                $bots[$key] = ['name' => $row['bot_name'], 'type' => $row['bot_type'], 'hits' => 0];
            }
            $bots[$key]['hits'] += (int)$row['hits'];
        }

        // Stats tables (bot_name dimension)
        $statsTables = [
            AiBotDatabaseStorage::TABLE_HOURLY_STATS => 'hour',
            AiBotDatabaseStorage::TABLE_DAILY_STATS => 'day',
            AiBotDatabaseStorage::TABLE_MONTHLY_STATS => 'month',
        ];

        foreach ($statsTables as $table => $timeField) {
            $sql = 'SELECT value, SUM(hits) AS total_hits FROM ' . $table
                . ' WHERE dimension = ? AND ' . $timeField . ' >= ? AND ' . $timeField . ' <= ?';
            $params = ['bot_name', $startTs, $endTs];
            $types = [ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER];

            if ($rootPageId !== null) {
                $sql .= ' AND site_root = ?';
                $params[] = $rootPageId;
                $types[] = ParameterType::INTEGER;
            }

            $sql .= ' GROUP BY value';
            $results = $connection->executeQuery($sql, $params, $types)->fetchAllAssociative();

            foreach ($results as $row) {
                $key = $row['value'];
                if (!isset($bots[$key])) {
                    // Get bot_type from bot_type dimension stats
                    $bots[$key] = ['name' => $row['value'], 'type' => '', 'hits' => 0];
                }
                $bots[$key]['hits'] += (int)$row['total_hits'];
            }
        }

        return $bots;
    }

    private function calculateTrend(int $current, int $previous): array
    {
        if ($previous === 0) {
            if ($current > 0) {
                return ['direction' => 'up', 'percent' => null, 'isNew' => true];
            }
            return ['direction' => 'neutral', 'percent' => 0, 'isNew' => false];
        }

        $change = (($current - $previous) / $previous) * 100;
        $direction = $change > 0 ? 'up' : ($change < 0 ? 'down' : 'neutral');

        return [
            'direction' => $direction,
            'percent' => round(abs($change), 1),
            'isNew' => false,
        ];
    }

    /** @var array<int, list<int>> */
    private array $pageIdCache = [];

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
