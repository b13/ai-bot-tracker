<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Functional\EventListener;

use B13\AiBotTracker\EventListener\PageModuleStatisticsListener;
use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class PageModuleStatisticsListenerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    #[Test]
    public function dailyHitsAreCountedPerDayOnEveryDatabase(): void
    {
        $today = new \DateTimeImmutable('today 12:00');
        $this->addRow($today->getTimestamp());
        $this->addRow($today->getTimestamp() + 60);
        $this->addRow($today->modify('-2 days')->getTimestamp());
        $this->addRow($today->modify('-30 days')->getTimestamp());

        $days = $this->invoke('getDailyHits', [1], 7);

        self::assertCount(7, $days);
        self::assertSame(['date' => (new \DateTimeImmutable('today'))->getTimestamp(), 'hits' => 2], $days[6]);
        self::assertSame(['date' => (new \DateTimeImmutable('-6 days midnight'))->getTimestamp(), 'hits' => 0], $days[0]);
        self::assertSame(1, $days[4]['hits']);
        self::assertSame(3, array_sum(array_column($days, 'hits')));
    }

    #[Test]
    public function dailyHitsIncludeAggregatedHours(): void
    {
        $yesterday = new \DateTimeImmutable('yesterday 10:00');
        $this->addRow($yesterday->getTimestamp());
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_HOURLY);
        $connection->insert(AiBotDatabaseStorage::TABLE_HOURLY, ['page' => 1, 'hour' => $yesterday->modify('-1 hour')->getTimestamp(), 'hits' => 4]);
        $connection->insert(AiBotDatabaseStorage::TABLE_HOURLY, ['page' => 2, 'hour' => $yesterday->getTimestamp(), 'hits' => 9]);
        $connection->insert(AiBotDatabaseStorage::TABLE_HOURLY, ['page' => 1, 'hour' => $yesterday->modify('-20 days')->getTimestamp(), 'hits' => 9]);

        $days = $this->invoke('getDailyHits', [1], 7);

        self::assertSame(5, $days[5]['hits']);
        self::assertSame(5, array_sum(array_column($days, 'hits')));
    }

    #[Test]
    public function topBotsCoverTheSamePeriodAsTheDailyTable(): void
    {
        $today = new \DateTimeImmutable('today 12:00');
        $this->addRow($today->getTimestamp(), 'ClaudeBot');
        $this->addRow($today->modify('-6 days')->getTimestamp(), 'ClaudeBot');
        $this->addRow($today->modify('-1 day')->getTimestamp());
        $this->addRow($today->modify('-7 days')->getTimestamp());
        $this->addRow($today->modify('-8 days')->getTimestamp());

        $bots = $this->invoke('getTopBots', [1], 5, 7);

        self::assertSame(['ClaudeBot', 'ChatGPT-User'], array_column($bots, 'bot_name'));
        self::assertSame([2, 1], array_map('intval', array_column($bots, 'hits')));
    }

    #[Test]
    public function barsAreScaledToTheBusiestDay(): void
    {
        $days = $this->invoke('addBarHeights', [['date' => 0, 'hits' => 0], ['date' => 1, 'hits' => 1], ['date' => 2, 'hits' => 20], ['date' => 3, 'hits' => 10]], 24);

        self::assertSame([1, 2, 24, 12], array_column($days, 'height'));
        self::assertSame([23, 22, 0, 12], array_column($days, 'y'));
        self::assertSame([0, 14, 28, 42], array_column($days, 'x'));
    }

    private function invoke(string $method, mixed ...$arguments): mixed
    {
        $listener = $this->get(PageModuleStatisticsListener::class);
        return (new \ReflectionMethod($listener, $method))->invoke($listener, ...$arguments);
    }

    private function addRow(int $timestamp, string $botName = 'ChatGPT-User'): void
    {
        $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME)->insert(AiBotDatabaseStorage::TABLE_NAME, [
            'page' => 1, 'bot_name' => $botName, 'bot_type' => 'ai_crawler', 'timestamp' => $timestamp, 'format' => 'html',
        ]);
    }
}
