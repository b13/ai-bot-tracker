<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Command;

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;

#[AsCommand(
    name: 'ai-bot-tracker:aggregate',
    description: 'Aggregate AI bot tracking data to reduce database size'
)]
class AggregateAiBotViewsCommand extends Command
{
    private const DEFAULT_RAW_RETENTION_DAYS = 8;
    private const DEFAULT_HOURLY_RETENTION_DAYS = 32;
    private const DEFAULT_DAILY_RETENTION_DAYS = 400;

    private const DIMENSIONS = ['bot_name', 'bot_type', 'country', 'language', 'format', 'cdn'];

    /** @var array<int, int> page UID => site root UID, built lazily */
    private array $pageToSiteRootMap = [];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'raw-retention',
                'r',
                InputOption::VALUE_REQUIRED,
                'Days to keep raw data before aggregating to hourly (default: 8)',
                self::DEFAULT_RAW_RETENTION_DAYS
            )
            ->addOption(
                'hourly-retention',
                'H',
                InputOption::VALUE_REQUIRED,
                'Days to keep hourly data before aggregating to daily (default: 32)',
                self::DEFAULT_HOURLY_RETENTION_DAYS
            )
            ->addOption(
                'daily-retention',
                'd',
                InputOption::VALUE_REQUIRED,
                'Days to keep daily data before aggregating to monthly (default: 400)',
                self::DEFAULT_DAILY_RETENTION_DAYS
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Show what would be done without making changes'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $rawRetentionDays = (int)$input->getOption('raw-retention');
        $hourlyRetentionDays = (int)$input->getOption('hourly-retention');
        $dailyRetentionDays = (int)$input->getOption('daily-retention');
        $dryRun = (bool)$input->getOption('dry-run');

        $locker = $this->lockFactory->createLocker('ai-bot-tracker-aggregate', LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE);
        if (!$locker->acquire()) {
            $io->warning('Another aggregation process is already running, skipping.');
            return Command::SUCCESS;
        }

        try {
            if ($dryRun) {
                $io->note('Dry run mode - no changes will be made');
            }

            $io->title('AI Bot Tracker Data Aggregation');

            $io->section('Step 1: Aggregate raw data to hourly');
            $rawCutoff = new \DateTimeImmutable('-' . $rawRetentionDays . ' days 00:00:00');
            $this->aggregateRawToHourly($io, $rawCutoff, $dryRun);

            $io->section('Step 2: Aggregate hourly data to daily');
            $hourlyCutoff = new \DateTimeImmutable('-' . $hourlyRetentionDays . ' days 00:00:00');
            $this->aggregateHourlyToDaily($io, $hourlyCutoff, $dryRun);

            $io->section('Step 3: Aggregate daily data to monthly');
            $dailyCutoff = new \DateTimeImmutable('-' . $dailyRetentionDays . ' days 00:00:00');
            $this->aggregateDailyToMonthly($io, $dailyCutoff, $dryRun);

            $io->success('Aggregation completed');
        } finally {
            $locker->release();
        }

        return Command::SUCCESS;
    }

    private function aggregateRawToHourly(SymfonyStyle $io, \DateTimeInterface $cutoff, bool $dryRun): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_NAME);

        $count = $queryBuilder
            ->count('*')
            ->from(AiBotDatabaseStorage::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->lt('timestamp', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeQuery()
            ->fetchOne();

        $io->text(sprintf('Found %d raw records older than %s', $count, $cutoff->format('Y-m-d H:i:s')));

        if ($count === 0) {
            $io->text('Nothing to aggregate');
            return;
        }

        if ($dryRun) {
            $io->text('[DRY RUN] Would aggregate and delete these records');
            return;
        }

        // Aggregate by page and hour
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_NAME);
        $results = $queryBuilder
            ->select('page')
            ->addSelectLiteral(
                'FLOOR(timestamp / 3600) * 3600 AS hour_start',
                'COUNT(*) AS hits'
            )
            ->from(AiBotDatabaseStorage::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->lt('timestamp', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->groupBy('page')
            ->addGroupBy('hour_start')
            ->executeQuery()
            ->fetchAllAssociative();

        $io->text(sprintf('Aggregating into %d hourly records', count($results)));

        $hourlyConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_HOURLY);
        foreach ($results as $row) {
            $hourlyConnection->executeStatement(
                'INSERT INTO ' . AiBotDatabaseStorage::TABLE_HOURLY . ' (page, hour, hits)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = hits + ?',
                [
                    (int)$row['page'],
                    (int)$row['hour_start'],
                    (int)$row['hits'],
                    (int)$row['hits'],
                ],
                [
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                ]
            );
        }

        // Aggregate dimension stats from raw data
        $this->aggregateRawDimensionStats($io, $cutoff);

        // Delete aggregated raw data
        $deleteQueryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_NAME);
        $deleted = $deleteQueryBuilder
            ->delete(AiBotDatabaseStorage::TABLE_NAME)
            ->where(
                $deleteQueryBuilder->expr()->lt('timestamp', $deleteQueryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeStatement();

        $io->text(sprintf('Deleted %d raw records', $deleted));
    }

    private function aggregateRawDimensionStats(SymfonyStyle $io, \DateTimeInterface $cutoff): void
    {
        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $statsConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_HOURLY_STATS);
        $pageToSiteRoot = $this->getPageToSiteRootMap();
        $totalStatsRows = 0;

        foreach (self::DIMENSIONS as $dimension) {
            $quotedDimension = $connection->quoteIdentifier($dimension);
            $sql = 'SELECT page, ' . $quotedDimension . ' AS dim_value,
                        FLOOR(timestamp / 3600) * 3600 AS hour_start,
                        COUNT(*) AS hits
                    FROM ' . AiBotDatabaseStorage::TABLE_NAME . '
                    WHERE timestamp < ?
                        AND ' . $quotedDimension . ' != \'\'
                    GROUP BY page, dim_value, hour_start';

            $results = $connection->executeQuery($sql, [$cutoff->getTimestamp()], [ParameterType::INTEGER])->fetchAllAssociative();

            // Re-aggregate by site root
            $bySiteRoot = [];
            foreach ($results as $row) {
                $siteRoot = $pageToSiteRoot[(int)$row['page']] ?? 0;
                $key = $row['dim_value'] . '_' . $siteRoot . '_' . $row['hour_start'];
                if (!isset($bySiteRoot[$key])) {
                    $bySiteRoot[$key] = [
                        'value' => $row['dim_value'],
                        'site_root' => $siteRoot,
                        'hour_start' => (int)$row['hour_start'],
                        'hits' => 0,
                    ];
                }
                $bySiteRoot[$key]['hits'] += (int)$row['hits'];
            }

            foreach ($bySiteRoot as $row) {
                $statsConnection->executeStatement(
                    'INSERT INTO ' . AiBotDatabaseStorage::TABLE_HOURLY_STATS . ' (dimension, value, site_root, hour, hits)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE hits = hits + ?',
                    [
                        $dimension,
                        $row['value'],
                        $row['site_root'],
                        $row['hour_start'],
                        $row['hits'],
                        $row['hits'],
                    ],
                    [
                        ParameterType::STRING,
                        ParameterType::STRING,
                        ParameterType::INTEGER,
                        ParameterType::INTEGER,
                        ParameterType::INTEGER,
                        ParameterType::INTEGER,
                    ]
                );
                $totalStatsRows++;
            }
        }

        $io->text(sprintf('Aggregated %d dimension stats rows into hourly_stats', $totalStatsRows));
    }

    private function aggregateHourlyToDaily(SymfonyStyle $io, \DateTimeInterface $cutoff, bool $dryRun): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_HOURLY);

        $count = $queryBuilder
            ->count('*')
            ->from(AiBotDatabaseStorage::TABLE_HOURLY)
            ->where(
                $queryBuilder->expr()->lt('hour', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeQuery()
            ->fetchOne();

        $io->text(sprintf('Found %d hourly records older than %s', $count, $cutoff->format('Y-m-d H:i:s')));

        if ($count === 0) {
            $io->text('Nothing to aggregate');
            return;
        }

        if ($dryRun) {
            $io->text('[DRY RUN] Would aggregate and delete these records');
            return;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_HOURLY);
        $results = $queryBuilder
            ->select('page')
            ->addSelectLiteral(
                'FLOOR(hour / 86400) * 86400 AS day_start',
                'SUM(hits) AS total_hits'
            )
            ->from(AiBotDatabaseStorage::TABLE_HOURLY)
            ->where(
                $queryBuilder->expr()->lt('hour', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->groupBy('page')
            ->addGroupBy('day_start')
            ->executeQuery()
            ->fetchAllAssociative();

        $io->text(sprintf('Aggregating into %d daily records', count($results)));

        $dailyConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_DAILY);
        foreach ($results as $row) {
            $dailyConnection->executeStatement(
                'INSERT INTO ' . AiBotDatabaseStorage::TABLE_DAILY . ' (page, day, hits)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = hits + ?',
                [
                    (int)$row['page'],
                    (int)$row['day_start'],
                    (int)$row['total_hits'],
                    (int)$row['total_hits'],
                ],
                [
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                ]
            );
        }

        // Aggregate hourly dimension stats to daily
        $this->aggregateHourlyDimensionStats($io, $cutoff);

        // Delete aggregated hourly data
        $deleteQueryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_HOURLY);
        $deleted = $deleteQueryBuilder
            ->delete(AiBotDatabaseStorage::TABLE_HOURLY)
            ->where(
                $deleteQueryBuilder->expr()->lt('hour', $deleteQueryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeStatement();

        $io->text(sprintf('Deleted %d hourly records', $deleted));
    }

    private function aggregateHourlyDimensionStats(SymfonyStyle $io, \DateTimeInterface $cutoff): void
    {
        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_HOURLY_STATS);

        $count = (int)$connection->executeQuery(
            'SELECT COUNT(*) FROM ' . AiBotDatabaseStorage::TABLE_HOURLY_STATS . ' WHERE hour < ?',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        )->fetchOne();

        if ($count === 0) {
            $io->text('No hourly stats to aggregate');
            return;
        }

        $results = $connection->executeQuery(
            'SELECT dimension, value, site_root, FLOOR(hour / 86400) * 86400 AS day_start, SUM(hits) AS total_hits
             FROM ' . AiBotDatabaseStorage::TABLE_HOURLY_STATS . '
             WHERE hour < ?
             GROUP BY dimension, value, site_root, day_start',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        )->fetchAllAssociative();

        $dailyConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_DAILY_STATS);
        foreach ($results as $row) {
            $dailyConnection->executeStatement(
                'INSERT INTO ' . AiBotDatabaseStorage::TABLE_DAILY_STATS . ' (dimension, value, site_root, day, hits)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = hits + ?',
                [
                    $row['dimension'],
                    $row['value'],
                    (int)$row['site_root'],
                    (int)$row['day_start'],
                    (int)$row['total_hits'],
                    (int)$row['total_hits'],
                ],
                [
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                ]
            );
        }

        $deleted = $connection->executeStatement(
            'DELETE FROM ' . AiBotDatabaseStorage::TABLE_HOURLY_STATS . ' WHERE hour < ?',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        );

        $io->text(sprintf('Aggregated %d hourly stats into %d daily stats rows', $deleted, count($results)));
    }

    private function aggregateDailyToMonthly(SymfonyStyle $io, \DateTimeInterface $cutoff, bool $dryRun): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_DAILY);

        $count = $queryBuilder
            ->count('*')
            ->from(AiBotDatabaseStorage::TABLE_DAILY)
            ->where(
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeQuery()
            ->fetchOne();

        $io->text(sprintf('Found %d daily records older than %s', $count, $cutoff->format('Y-m-d H:i:s')));

        if ($count === 0) {
            $io->text('Nothing to aggregate');
            return;
        }

        if ($dryRun) {
            $io->text('[DRY RUN] Would aggregate and delete these records');
            return;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_DAILY);
        $results = $queryBuilder
            ->select('page', 'day', 'hits')
            ->from(AiBotDatabaseStorage::TABLE_DAILY)
            ->where(
                $queryBuilder->expr()->lt('day', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        // Group by page and month in PHP for accurate month boundaries
        $monthlyData = [];
        foreach ($results as $row) {
            $date = new \DateTimeImmutable('@' . $row['day']);
            $monthStart = $date->modify('first day of this month 00:00:00')->getTimestamp();
            $key = $row['page'] . '_' . $monthStart;

            if (!isset($monthlyData[$key])) {
                $monthlyData[$key] = [
                    'page' => (int)$row['page'],
                    'month' => $monthStart,
                    'hits' => 0,
                ];
            }
            $monthlyData[$key]['hits'] += (int)$row['hits'];
        }

        $io->text(sprintf('Aggregating into %d monthly records', count($monthlyData)));

        $monthlyConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_MONTHLY);
        foreach ($monthlyData as $row) {
            $monthlyConnection->executeStatement(
                'INSERT INTO ' . AiBotDatabaseStorage::TABLE_MONTHLY . ' (page, month, hits)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = hits + ?',
                [
                    $row['page'],
                    $row['month'],
                    $row['hits'],
                    $row['hits'],
                ],
                [
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                ]
            );
        }

        // Aggregate daily dimension stats to monthly
        $this->aggregateDailyDimensionStats($io, $cutoff);

        // Delete aggregated daily data
        $deleteQueryBuilder = $this->connectionPool->getQueryBuilderForTable(AiBotDatabaseStorage::TABLE_DAILY);
        $deleted = $deleteQueryBuilder
            ->delete(AiBotDatabaseStorage::TABLE_DAILY)
            ->where(
                $deleteQueryBuilder->expr()->lt('day', $deleteQueryBuilder->createNamedParameter($cutoff->getTimestamp(), ParameterType::INTEGER))
            )
            ->executeStatement();

        $io->text(sprintf('Deleted %d daily records', $deleted));
    }

    private function aggregateDailyDimensionStats(SymfonyStyle $io, \DateTimeInterface $cutoff): void
    {
        $connection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_DAILY_STATS);

        $count = (int)$connection->executeQuery(
            'SELECT COUNT(*) FROM ' . AiBotDatabaseStorage::TABLE_DAILY_STATS . ' WHERE day < ?',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        )->fetchOne();

        if ($count === 0) {
            $io->text('No daily stats to aggregate');
            return;
        }

        $results = $connection->executeQuery(
            'SELECT dimension, value, site_root, day, hits FROM ' . AiBotDatabaseStorage::TABLE_DAILY_STATS . ' WHERE day < ?',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        )->fetchAllAssociative();

        $monthlyData = [];
        foreach ($results as $row) {
            $date = new \DateTimeImmutable('@' . $row['day']);
            $monthStart = $date->modify('first day of this month 00:00:00')->getTimestamp();
            $key = $row['dimension'] . '_' . $row['value'] . '_' . $row['site_root'] . '_' . $monthStart;

            if (!isset($monthlyData[$key])) {
                $monthlyData[$key] = [
                    'dimension' => $row['dimension'],
                    'value' => $row['value'],
                    'site_root' => (int)$row['site_root'],
                    'month' => $monthStart,
                    'hits' => 0,
                ];
            }
            $monthlyData[$key]['hits'] += (int)$row['hits'];
        }

        $monthlyConnection = $this->connectionPool->getConnectionForTable(AiBotDatabaseStorage::TABLE_MONTHLY_STATS);
        foreach ($monthlyData as $row) {
            $monthlyConnection->executeStatement(
                'INSERT INTO ' . AiBotDatabaseStorage::TABLE_MONTHLY_STATS . ' (dimension, value, site_root, month, hits)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE hits = hits + ?',
                [
                    $row['dimension'],
                    $row['value'],
                    $row['site_root'],
                    $row['month'],
                    $row['hits'],
                    $row['hits'],
                ],
                [
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                    ParameterType::INTEGER,
                ]
            );
        }

        $deleted = $connection->executeStatement(
            'DELETE FROM ' . AiBotDatabaseStorage::TABLE_DAILY_STATS . ' WHERE day < ?',
            [$cutoff->getTimestamp()],
            [ParameterType::INTEGER]
        );

        $io->text(sprintf('Aggregated %d daily stats into %d monthly stats rows', $deleted, count($monthlyData)));
    }

    /**
     * @return array<int, int>
     */
    private function getPageToSiteRootMap(): array
    {
        if ($this->pageToSiteRootMap !== []) {
            return $this->pageToSiteRootMap;
        }

        $connection = $this->connectionPool->getConnectionForTable('pages');
        $pages = $connection->executeQuery(
            'SELECT uid, pid, is_siteroot FROM pages WHERE deleted = 0'
        )->fetchAllAssociative();

        $parentMap = [];
        $siteRootSet = [];
        foreach ($pages as $page) {
            $parentMap[(int)$page['uid']] = (int)$page['pid'];
            if ((int)$page['is_siteroot'] === 1) {
                $siteRootSet[(int)$page['uid']] = true;
            }
        }

        $cache = [];
        $resolve = function (int $uid) use ($parentMap, $siteRootSet, &$cache, &$resolve): int {
            if (isset($cache[$uid])) {
                return $cache[$uid];
            }
            if (isset($siteRootSet[$uid])) {
                return $cache[$uid] = $uid;
            }
            $parent = $parentMap[$uid] ?? 0;
            if ($parent === 0) {
                return $cache[$uid] = 0;
            }
            return $cache[$uid] = $resolve($parent);
        };

        foreach ($parentMap as $uid => $pid) {
            $this->pageToSiteRootMap[$uid] = $resolve($uid);
        }

        return $this->pageToSiteRootMap;
    }
}
