<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\EventListener;

use B13\PageInfoTabs\Event\CollectPageInfoSectionsEvent;
use B13\PageInfoTabs\Model\Section;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\ConnectionPool;

#[AsEventListener(
    identifier: 'b13/ai-bot-tracker/page-info-tabs-section',
)]
final class PageInfoTabsSectionProvider
{
    private const TABLE = 'tx_ai_bot_tracker_count';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function __invoke(CollectPageInfoSectionsEvent $event): void
    {
        $pageId = (int)($event->getRequest()->getQueryParams()['id'] ?? 0);
        if ($pageId <= 0) {
            return;
        }

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);

        // Total AI bot hits for this page
        $totalHits = (int)$connection->executeQuery(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE page = ?',
            [$pageId],
            [ParameterType::INTEGER]
        )->fetchOne();

        if ($totalHits === 0) {
            return;
        }

        // Last 7 days hits
        $sevenDaysAgo = time() - 7 * 86400;
        $last7Days = (int)$connection->executeQuery(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE page = ? AND timestamp >= ?',
            [$pageId, $sevenDaysAgo],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        )->fetchOne();

        // Last 30 days hits
        $thirtyDaysAgo = time() - 30 * 86400;
        $last30Days = (int)$connection->executeQuery(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE page = ? AND timestamp >= ?',
            [$pageId, $thirtyDaysAgo],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        )->fetchOne();

        // Top bots for this page
        $topBots = $connection->executeQuery(
            'SELECT bot_name, COUNT(*) AS hits FROM ' . self::TABLE
            . ' WHERE page = ? GROUP BY bot_name ORDER BY hits DESC LIMIT 5',
            [$pageId],
            [ParameterType::INTEGER]
        )->fetchAllAssociative();

        // Build HTML summary
        $html = '<div>';
        $html .= '<strong>AI Bot Consumption</strong><br>';
        $html .= '<table class="table table-sm table-striped" style="max-width: 500px;">';
        $html .= '<tbody>';
        $html .= '<tr><td>Total hits</td><td><strong>' . $totalHits . '</strong></td></tr>';
        $html .= '<tr><td>Last 7 days</td><td>' . $last7Days . '</td></tr>';
        $html .= '<tr><td>Last 30 days</td><td>' . $last30Days . '</td></tr>';
        $html .= '</tbody></table>';

        if ($topBots !== []) {
            $html .= '<strong>Top Bots</strong>';
            $html .= '<table class="table table-sm table-striped" style="max-width: 500px;">';
            $html .= '<thead><tr><th>Bot</th><th>Hits</th></tr></thead>';
            $html .= '<tbody>';
            foreach ($topBots as $bot) {
                $html .= '<tr><td>' . htmlspecialchars($bot['bot_name']) . '</td><td>' . (int)$bot['hits'] . '</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        $html .= '</div>';

        $event->addSection(new Section(
            identifier: 'ai-bot-tracker',
            label: 'AI Bot Stats',
            content: $html,
            priority: 30,
        ));
    }
}
