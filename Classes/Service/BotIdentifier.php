<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Service;

use DeviceDetector\DeviceDetector;

final class BotIdentifier
{
    private const AI_BOT_NAMES = [
        'GPTBot',
        'ChatGPT-User',
        'OAI-SearchBot',
        'ClaudeBot',
        'Claude-Web',
        'PerplexityBot',
        'Google-Extended',
        'Gemini',
        'Applebot-Extended',
        'Bytespider',
        'CCBot',
        'Diffbot',
        'FacebookBot',
        'Meta-ExternalAgent',
        'cohere-ai',
        'Amazonbot',
    ];

    /**
     * @return array{name: string, type: string}
     */
    public function identify(string $userAgent): array
    {
        $dd = new DeviceDetector($userAgent);
        $dd->parse();

        if ($dd->isBot()) {
            $bot = $dd->getBot();
            $name = $bot['name'] ?? 'unknown_bot';
            $category = $bot['category'] ?? '';

            $type = match (true) {
                in_array($name, self::AI_BOT_NAMES, true) => 'ai_crawler',
                $category === 'Search bot' => 'search_engine',
                $category === 'Feed Fetcher' => 'feed_reader',
                default => 'bot',
            };

            return ['name' => $name, 'type' => $type];
        }

        return ['name' => 'human', 'type' => 'human'];
    }
}
