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

        $listener = $this->get(PageModuleStatisticsListener::class);
        $days = (new \ReflectionMethod($listener, 'getDailyHits'))->invoke($listener, [1], 7);

        self::assertCount(8, $days);
        self::assertSame(['date' => $today->format('M j'), 'hits' => 2], $days[7]);
        self::assertSame(['date' => $today->modify('-2 days')->format('M j'), 'hits' => 1], $days[5]);
        self::assertSame(3, array_sum(array_column($days, 'hits')));
    }

    private function addRow(int $timestamp): void
    {
        $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME)->insert(AiBotDatabaseStorage::TABLE_NAME, [
            'page' => 1, 'bot_name' => 'ChatGPT-User', 'bot_type' => 'ai_crawler', 'timestamp' => $timestamp, 'format' => 'html',
        ]);
    }
}
