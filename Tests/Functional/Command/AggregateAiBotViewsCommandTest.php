<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Functional\Command;

use B13\AiBotTracker\Command\AggregateAiBotViewsCommand;
use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AggregateAiBotViewsCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        if (!$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('The aggregation uses MySQL/MariaDB syntax.');
        }
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1, 'pid' => 0, 'title' => 'Home', 'is_siteroot' => 1, 'doktype' => 1,
        ]);
    }

    #[Test]
    public function formatIsKeptAsDimension(): void
    {
        $old = strtotime('-10 days 12:00:00');
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        foreach (['html', 'html', 'markdown'] as $format) {
            $connection->insert(AiBotDatabaseStorage::TABLE_NAME, [
                'page' => 1, 'bot_name' => 'GPTBot', 'bot_type' => 'ai_crawler', 'timestamp' => $old, 'format' => $format,
            ]);
        }

        (new CommandTester($this->get(AggregateAiBotViewsCommand::class)))->execute([]);

        $stats = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_HOURLY_STATS)
            ->select(['value', 'hits', 'site_root'], AiBotDatabaseStorage::TABLE_HOURLY_STATS, ['dimension' => 'format'], [], ['value' => 'ASC'])
            ->fetchAllAssociative();
        self::assertSame(
            [['value' => 'html', 'hits' => 2, 'site_root' => 1], ['value' => 'markdown', 'hits' => 1, 'site_root' => 1]],
            array_map(static fn(array $row): array => ['value' => $row['value'], 'hits' => (int)$row['hits'], 'site_root' => (int)$row['site_root']], $stats),
        );
        self::assertSame(0, $connection->count('*', AiBotDatabaseStorage::TABLE_NAME, []));
    }

    #[Test]
    public function rowsWithoutFormatDefaultToMarkdown(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        $connection->insert(AiBotDatabaseStorage::TABLE_NAME, ['page' => 1, 'bot_name' => 'GPTBot', 'bot_type' => 'ai_crawler', 'timestamp' => time()]);

        self::assertSame('markdown', $connection->select(['format'], AiBotDatabaseStorage::TABLE_NAME)->fetchOne());
    }
}
