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

use B13\AiBotTracker\Storage\AggregatingAiBotStorage;
use TYPO3\CMS\Backend\Utility\BackendUtility;

class TopPagesDataProvider
{
    public function __construct(
        private readonly AggregatingAiBotStorage $storage,
    ) {}

    public function getTopPages(int $days = 30, int $limit = 10, ?int $rootPageId = null): array
    {
        $currentStart = new \DateTimeImmutable('-' . $days . ' days 00:00:00');
        $currentEnd = new \DateTimeImmutable('now');
        $previousStart = new \DateTimeImmutable('-' . ($days * 2) . ' days 00:00:00');
        $previousEnd = $currentStart;

        $topPages = $this->storage->getMostViewed(1000, $currentStart, $currentEnd);
        $aggregatedViews = $this->aggregateViewsByCanonicalPage($topPages, $rootPageId);

        $previousPeriodViews = $this->getPreviousPeriodViews($previousStart, $previousEnd, $rootPageId);

        uasort($aggregatedViews, fn($a, $b) => $b['hits'] - $a['hits']);

        $result = [];
        foreach ($aggregatedViews as $canonicalPageId => $data) {
            $pageRecord = BackendUtility::getRecord('pages', $canonicalPageId);
            if (!$pageRecord) {
                continue;
            }

            $currentHits = $data['hits'];
            $previousHits = $previousPeriodViews[$canonicalPageId] ?? 0;

            $result[] = [
                'uid' => $canonicalPageId,
                'title' => $pageRecord['title'],
                'hits' => $currentHits,
                'previousHits' => $previousHits,
                'trend' => $this->calculateTrend($currentHits, $previousHits),
            ];

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    protected function aggregateViewsByCanonicalPage(array $pageViews, ?int $rootPageId): array
    {
        $aggregated = [];

        foreach ($pageViews as $page) {
            $pageId = (int)$page['page'];
            $hits = (int)$page['hits'];

            $canonicalPageId = $this->getCanonicalPageId($pageId);
            if ($canonicalPageId === null) {
                continue;
            }

            if ($rootPageId !== null && !$this->isPageInRootline($canonicalPageId, $rootPageId)) {
                continue;
            }

            if (!isset($aggregated[$canonicalPageId])) {
                $aggregated[$canonicalPageId] = ['hits' => 0];
            }
            $aggregated[$canonicalPageId]['hits'] += $hits;
        }

        return $aggregated;
    }

    protected function getCanonicalPageId(int $pageId): ?int
    {
        $pageRecord = BackendUtility::getRecord('pages', $pageId, 'uid, sys_language_uid, l10n_parent');
        if ($pageRecord === null) {
            return null;
        }

        if ((int)$pageRecord['sys_language_uid'] > 0 && (int)$pageRecord['l10n_parent'] > 0) {
            return (int)$pageRecord['l10n_parent'];
        }

        return $pageId;
    }

    protected function getPreviousPeriodViews(\DateTimeInterface $start, \DateTimeInterface $end, ?int $rootPageId): array
    {
        $topPages = $this->storage->getMostViewed(1000, $start, $end);
        $aggregated = $this->aggregateViewsByCanonicalPage($topPages, $rootPageId);

        $views = [];
        foreach ($aggregated as $canonicalPageId => $data) {
            $views[$canonicalPageId] = $data['hits'];
        }
        return $views;
    }

    protected function calculateTrend(int $current, int $previous): array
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

    protected function isPageInRootline(int $pageId, int $rootPageId): bool
    {
        $rootline = BackendUtility::BEgetRootLine($pageId);
        foreach ($rootline as $page) {
            if ((int)$page['uid'] === $rootPageId) {
                return true;
            }
        }

        $pageRecord = BackendUtility::getRecord('pages', $pageId, 'sys_language_uid, l10n_parent');
        if ($pageRecord && (int)$pageRecord['sys_language_uid'] > 0 && (int)$pageRecord['l10n_parent'] > 0) {
            return $this->isPageInRootline((int)$pageRecord['l10n_parent'], $rootPageId);
        }

        return false;
    }
}
