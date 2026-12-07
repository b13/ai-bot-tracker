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

class AiBotDatabaseStorage
{
    public const TABLE_NAME = 'tx_ai_bot_tracker_count';
    public const TABLE_HOURLY = 'tx_ai_bot_tracker_hourly';
    public const TABLE_DAILY = 'tx_ai_bot_tracker_daily';
    public const TABLE_MONTHLY = 'tx_ai_bot_tracker_monthly';
    public const TABLE_HOURLY_STATS = 'tx_ai_bot_tracker_hourly_stats';
    public const TABLE_DAILY_STATS = 'tx_ai_bot_tracker_daily_stats';
    public const TABLE_MONTHLY_STATS = 'tx_ai_bot_tracker_monthly_stats';

    public function __construct(
        protected readonly ConnectionPool $connectionPool
    ) {}

    public function addView(
        int $pageId,
        string $botName,
        string $botType,
        string $language = '',
        string $country = '',
        string $format = 'markdown',
        string $cdn = '',
    ): void {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(
            self::TABLE_NAME,
            [
                'page' => $pageId,
                'bot_name' => $botName,
                'bot_type' => $botType,
                'timestamp' => time(),
                'language' => $language,
                'country' => $country,
                'format' => $format,
                'cdn' => $cdn,
            ],
            [
                'page' => ParameterType::INTEGER,
                'bot_name' => ParameterType::STRING,
                'bot_type' => ParameterType::STRING,
                'timestamp' => ParameterType::INTEGER,
                'language' => ParameterType::STRING,
                'country' => ParameterType::STRING,
                'format' => ParameterType::STRING,
                'cdn' => ParameterType::STRING,
            ]
        );
    }

    public function getMostViewed(int $limit = 10, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): array
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $startTs = $start?->getTimestamp() ?? 0;
        $endTs = $end?->getTimestamp() ?? time();

        $sql = 'SELECT page, COUNT(*) AS hits FROM ' . self::TABLE_NAME
            . ' WHERE timestamp >= ? AND timestamp <= ?';
        $params = [$startTs, $endTs];
        $paramTypes = [ParameterType::INTEGER, ParameterType::INTEGER];

        $sql .= ' GROUP BY page ORDER BY hits DESC LIMIT ' . $limit;

        return $connection->executeQuery($sql, $params, $paramTypes)->fetchAllAssociative();
    }

    public function getViewsForPage(int $pageId, ?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $startTs = $start?->getTimestamp() ?? 0;
        $endTs = $end?->getTimestamp() ?? time();

        $sql = 'SELECT COUNT(*) FROM ' . self::TABLE_NAME
            . ' WHERE page = ? AND timestamp >= ? AND timestamp <= ?';
        $params = [$pageId, $startTs, $endTs];

        return (int)$connection->executeQuery($sql, $params, [ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::INTEGER])->fetchOne();
    }
}
