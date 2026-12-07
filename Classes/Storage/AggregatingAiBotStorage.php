<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Storage;

use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;

class AggregatingAiBotStorage extends AiBotDatabaseStorage
{
    public function __construct(
        ConnectionPool $connectionPool
    ) {
        parent::__construct($connectionPool);
    }

    public function getMostViewed(int $limit = 10, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $startTs = $start?->getTimestamp() ?? 0;
        $endTs = $end?->getTimestamp() ?? time();

        $unions = [];
        $params = [];
        $paramTypes = [];

        foreach ($this->getAllTables() as $table) {
            $timestampField = $this->getTimestampFieldForTable($table);
            $hitsExpression = $table === self::TABLE_NAME ? '1' : 'hits';

            $unions[] = "SELECT page, $hitsExpression AS hits FROM $table WHERE $timestampField >= ? AND $timestampField <= ?";
            $params[] = $startTs;
            $params[] = $endTs;
            $paramTypes[] = ParameterType::INTEGER;
            $paramTypes[] = ParameterType::INTEGER;
        }

        $unionQuery = implode(' UNION ALL ', $unions);
        $sql = "SELECT page, SUM(hits) AS hits FROM ($unionQuery) AS combined GROUP BY page ORDER BY hits DESC LIMIT $limit";

        return $connection->executeQuery($sql, $params, $paramTypes)->fetchAllAssociative();
    }

    public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $startTs = $start?->getTimestamp() ?? 0;
        $endTs = $end?->getTimestamp() ?? time();

        $totalHits = 0;

        foreach ($this->getAllTables() as $table) {
            $timestampField = $this->getTimestampFieldForTable($table);

            if ($table === self::TABLE_NAME) {
                $sql = "SELECT COUNT(*) FROM $table WHERE page = ? AND $timestampField >= ? AND $timestampField <= ?";
            } else {
                $sql = "SELECT COALESCE(SUM(hits), 0) FROM $table WHERE page = ? AND $timestampField >= ? AND $timestampField <= ?";
            }

            $totalHits += (int)$connection->executeQuery($sql, [$pageId, $startTs, $endTs], [ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER])->fetchOne();
        }

        return $totalHits;
    }

    private function getAllTables(): array
    {
        return [
            self::TABLE_NAME,
            self::TABLE_HOURLY,
            self::TABLE_DAILY,
            self::TABLE_MONTHLY,
        ];
    }

    private function getTimestampFieldForTable(string $table): string
    {
        return match ($table) {
            self::TABLE_NAME => 'timestamp',
            self::TABLE_HOURLY => 'hour',
            self::TABLE_DAILY => 'day',
            self::TABLE_MONTHLY => 'month',
            default => 'timestamp',
        };
    }
}
