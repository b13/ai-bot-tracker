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
use B13\AiBotTracker\Widgets\Provider\TopBotsDataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TopBotsDataProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    #[Test]
    public function botsAreOrderedByHits(): void
    {
        $this->addRows('Amazonbot', 2);
        $this->addRows('ChatGPT-User', 5);
        $this->addRows('ClaudeBot', 3);

        $bots = $this->get(TopBotsDataProvider::class)->getTopBots(7, 2);

        self::assertSame(['ChatGPT-User', 'ClaudeBot'], array_column($bots, 'name'));
        self::assertSame([5, 3], array_column($bots, 'hits'));
    }

    private function addRows(string $botName, int $count): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME);
        for ($i = 0; $i < $count; $i++) {
            $connection->insert(AiBotDatabaseStorage::TABLE_NAME, [
                'page' => 1, 'bot_name' => $botName, 'bot_type' => 'ai_crawler', 'timestamp' => time() - 3600, 'format' => 'html',
            ]);
        }
    }
}
