<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Functional\Widgets;

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use B13\AiBotTracker\Widgets\Provider\BotDimensionDataProvider;
use B13\AiBotTracker\Widgets\Provider\MeasurementNoticeProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class MeasurementNoticeProviderTest extends FunctionalTestCase
{
    private const NOW = 1764676800; // 2025-12-02 12:00:00 UTC
    private const DAY = 86400;

    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    #[Test]
    public function emptyTableGivesNoNumbers(): void
    {
        $notices = $this->subject()->getNotices(30, null, self::NOW);

        self::assertSame(0, $notices['total']);
        self::assertSame(0, $notices['unidentifiedPercent']);
        self::assertNull($notices['previousUnidentifiedPercent']);
        self::assertFalse($notices['unidentifiedSpike']);
        self::assertSame('', $notices['cdn']);
        self::assertFalse($notices['cdnLowerBound']);
    }

    #[Test]
    public function unknownClientsAndBrowserUserAgentsAreNotIdentified(): void
    {
        $this->addRows(6, 'ai_crawler', self::NOW - self::DAY);
        $this->addRows(3, 'unknown', self::NOW - self::DAY);
        $this->addRows(1, 'human', self::NOW - self::DAY);

        $notices = $this->subject()->getNotices(30, null, self::NOW);

        self::assertSame(10, $notices['total']);
        self::assertSame(40, $notices['unidentifiedPercent']);
    }

    #[Test]
    public function aggregatedStatsAreIncluded(): void
    {
        $this->addRows(1, 'ai_crawler', self::NOW - self::DAY);
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_DAILY_STATS);
        $connection->insert(AiBotDatabaseStorage::TABLE_DAILY_STATS, [
            'dimension' => 'bot_type', 'value' => 'unknown', 'site_root' => 1, 'day' => self::NOW - 10 * self::DAY, 'hits' => 3,
        ]);

        $notices = $this->subject()->getNotices(30, null, self::NOW);

        self::assertSame(4, $notices['total']);
        self::assertSame(75, $notices['unidentifiedPercent']);
    }

    #[Test]
    public function riseOfTheUnidentifiedShareIsMarked(): void
    {
        // Previous period: 10 % unidentified
        $this->addRows(18, 'ai_crawler', self::NOW - 40 * self::DAY);
        $this->addRows(2, 'unknown', self::NOW - 40 * self::DAY);
        // Current period: 30 % unidentified
        $this->addRows(14, 'ai_crawler', self::NOW - self::DAY);
        $this->addRows(6, 'unknown', self::NOW - self::DAY);

        $notices = $this->subject()->getNotices(30, null, self::NOW);

        self::assertSame(30, $notices['unidentifiedPercent']);
        self::assertSame(10, $notices['previousUnidentifiedPercent']);
        self::assertTrue($notices['unidentifiedSpike']);
    }

    #[Test]
    public function smallRiseIsNotMarked(): void
    {
        $this->addRows(18, 'ai_crawler', self::NOW - 40 * self::DAY);
        $this->addRows(2, 'unknown', self::NOW - 40 * self::DAY);
        $this->addRows(17, 'ai_crawler', self::NOW - self::DAY);
        $this->addRows(3, 'unknown', self::NOW - self::DAY);

        self::assertFalse($this->subject()->getNotices(30, null, self::NOW)['unidentifiedSpike']);
    }

    #[Test]
    public function riseOnFewFetchesIsNotMarked(): void
    {
        $this->addRows(10, 'ai_crawler', self::NOW - 40 * self::DAY);
        $this->addRows(2, 'ai_crawler', self::NOW - self::DAY);
        $this->addRows(2, 'unknown', self::NOW - self::DAY);

        self::assertFalse($this->subject()->getNotices(30, null, self::NOW)['unidentifiedSpike']);
    }

    #[Test]
    public function detectedCdnMakesTheNumbersALowerBound(): void
    {
        $this->addRows(2, 'ai_crawler', self::NOW - self::DAY, 'cloudflare');
        $this->addRows(1, 'ai_crawler', self::NOW - self::DAY);

        $notices = $this->subject([$this->site(false)])->getNotices(30, null, self::NOW);

        self::assertSame('cloudflare', $notices['cdn']);
        self::assertSame('Cloudflare', $notices['cdnLabel']);
        self::assertTrue($notices['cdnLowerBound']);
    }

    #[Test]
    public function configuredCacheBypassRemovesTheLowerBound(): void
    {
        $this->addRows(1, 'ai_crawler', self::NOW - self::DAY, 'fastly');

        $notices = $this->subject([$this->site(true)])->getNotices(30, null, self::NOW);

        self::assertSame('fastly', $notices['cdn']);
        self::assertFalse($notices['cdnLowerBound']);
    }

    #[Test]
    public function everySiteNeedsTheBypassWhenAllSitesAreShown(): void
    {
        $this->addRows(1, 'ai_crawler', self::NOW - self::DAY, 'fastly');

        $notices = $this->subject([$this->site(true), $this->site(false, 2)])->getNotices(30, null, self::NOW);

        self::assertTrue($notices['cdnLowerBound']);
    }

    #[Test]
    public function fewCdnRowsAreIgnored(): void
    {
        $this->addRows(1, 'ai_crawler', self::NOW - self::DAY, 'cloudflare');
        $this->addRows(20, 'ai_crawler', self::NOW - self::DAY);

        $notices = $this->subject([$this->site(false)])->getNotices(30, null, self::NOW);

        self::assertSame('', $notices['cdn']);
        self::assertFalse($notices['cdnLowerBound']);
    }

    #[Test]
    public function oldCdnRowsAreIgnored(): void
    {
        $this->addRows(1, 'ai_crawler', self::NOW - 40 * self::DAY, 'cloudflare');

        $notices = $this->subject([$this->site(false)])->getNotices(30, null, self::NOW);

        self::assertSame('', $notices['cdn']);
        self::assertFalse($notices['cdnLowerBound']);
    }

    /**
     * @param list<Site> $sites
     */
    private function subject(array $sites = []): MeasurementNoticeProvider
    {
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn($sites);
        return new MeasurementNoticeProvider($this->get(BotDimensionDataProvider::class), $siteFinder);
    }

    private function site(bool $bypassConfigured, int $rootPageId = 1): Site
    {
        return new Site('site' . $rootPageId, $rootPageId, [
            'base' => 'https://example.com/',
            'settings' => ['ai_bot_tracker' => ['cdn' => ['bypassConfigured' => $bypassConfigured]]],
        ]);
    }

    private function addRows(int $count, string $botType, int $timestamp, string $cdn = ''): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        for ($i = 0; $i < $count; $i++) {
            $connection->insert(AiBotDatabaseStorage::TABLE_NAME, [
                'page' => 1, 'bot_name' => 'test', 'bot_type' => $botType, 'timestamp' => $timestamp, 'format' => 'html', 'cdn' => $cdn,
            ]);
        }
    }
}
