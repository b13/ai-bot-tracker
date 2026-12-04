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

use B13\AiBotTracker\Service\BotIdentifier;
use B13\AiBotTracker\Service\CdnDetector;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Collects what the widget numbers cannot tell: how many fetches could
 * not be attributed to a known bot, and whether a CDN in front of the
 * site hides fetches answered from its cache.
 */
class MeasurementNoticeProvider
{
    public const SETTING_CDN_BYPASS = 'ai_bot_tracker.cdn.bypassConfigured';

    /**
     * Fetches by these types cannot be attributed to a known bot: clients
     * that look automated but are not identified, and browser user agents
     * requesting Markdown.
     */
    public const UNIDENTIFIED_TYPES = [BotIdentifier::TYPE_UNKNOWN, BotIdentifier::TYPE_HUMAN];

    /**
     * The unidentified share counts as a spike when it grew by at least this
     * many percentage points against the previous period of the same length.
     */
    private const SPIKE_POINTS = 10.0;

    /**
     * Below this number of fetches in the current period no spike is
     * reported; a handful of requests swings the share too much.
     */
    private const SPIKE_MIN_FETCHES = 20;

    /**
     * A CDN counts as detected when at least this share of the fetches came
     * through it, so that a few requests with a forged header do not trigger
     * the notice.
     */
    private const CDN_MIN_SHARE = 0.05;

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(
        private readonly BotDimensionDataProvider $dimensionDataProvider,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @return array{total: int, unidentifiedPercent: int, previousUnidentifiedPercent: int|null, unidentifiedSpike: bool, cdn: string, cdnLabel: string, cdnLowerBound: bool}
     */
    public function getNotices(int $days, ?int $rootPageId = null, ?int $now = null): array
    {
        $rootPageId = $rootPageId !== null && $rootPageId > 0 ? $rootPageId : null;
        $now ??= time();
        $start = (new \DateTimeImmutable('@' . $now))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->modify('-' . $days . ' days')
            ->setTime(0, 0);
        $startTs = $start->getTimestamp();
        $previousStartTs = $start->modify('-' . $days . ' days')->getTimestamp();

        $cacheKey = $days . '|' . ($rootPageId ?? 0) . '|' . $startTs;
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        [$total, $unidentified] = $this->countUnidentified($startTs, null, $rootPageId);
        [$previousTotal, $previousUnidentified] = $this->countUnidentified($previousStartTs, $startTs, $rootPageId);

        $share = $total > 0 ? $unidentified / $total * 100 : 0.0;
        $previousShare = $previousTotal > 0 ? $previousUnidentified / $previousTotal * 100 : null;
        $unidentifiedSpike = $previousShare !== null
            && $total >= self::SPIKE_MIN_FETCHES
            && $share - $previousShare >= self::SPIKE_POINTS;

        $cdnTotals = $this->dimensionDataProvider->getTotals('cdn', $startTs, null, $rootPageId);
        arsort($cdnTotals);
        $cdn = (string)(array_key_first($cdnTotals) ?? '');
        if ($cdn !== '' && $cdnTotals[$cdn] < $total * self::CDN_MIN_SHARE) {
            $cdn = '';
        }

        return $this->cache[$cacheKey] = [
            'total' => $total,
            'unidentifiedPercent' => (int)round($share),
            'previousUnidentifiedPercent' => $previousShare !== null ? (int)round($previousShare) : null,
            'unidentifiedSpike' => $unidentifiedSpike,
            'cdn' => $cdn,
            'cdnLabel' => CdnDetector::label($cdn),
            'cdnLowerBound' => $cdn !== '' && !$this->isCdnBypassConfigured($rootPageId),
        ];
    }

    /**
     * @return array{0: int, 1: int} Total fetches and unidentified fetches
     */
    private function countUnidentified(int $startTs, ?int $endTs, ?int $rootPageId): array
    {
        $byType = $this->dimensionDataProvider->getTotals('bot_type', $startTs, $endTs, $rootPageId);
        $unidentified = 0;
        foreach (self::UNIDENTIFIED_TYPES as $type) {
            $unidentified += $byType[$type] ?? 0;
        }
        return [array_sum($byType), $unidentified];
    }

    /**
     * True when the site in question, or every site when no site is
     * selected, states that bot requests bypass the CDN cache.
     */
    private function isCdnBypassConfigured(?int $rootPageId): bool
    {
        if ($rootPageId !== null) {
            try {
                $sites = [$this->siteFinder->getSiteByRootPageId($rootPageId)];
            } catch (SiteNotFoundException) {
                return false;
            }
        } else {
            $sites = $this->siteFinder->getAllSites();
        }

        if ($sites === []) {
            return false;
        }
        foreach ($sites as $site) {
            if (!(bool)$site->getSettings()->get(self::SETTING_CDN_BYPASS, false)) {
                return false;
            }
        }
        return true;
    }
}
