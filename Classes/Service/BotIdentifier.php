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

/**
 * Classifies a request by its User-Agent header.
 *
 * The header is set by the client and proves nothing. A client that
 * presents itself as a regular browser is classified as "human", whatever
 * it really is.
 */
final class BotIdentifier
{
    public const TYPE_AI = 'ai_crawler';
    public const TYPE_SEARCH = 'search_engine';
    public const TYPE_FEED = 'feed_reader';
    public const TYPE_BOT = 'bot';
    public const TYPE_UNKNOWN = 'unknown';
    public const TYPE_HUMAN = 'human';

    /**
     * User-Agent tokens of AI agents, matched case-insensitively. They are
     * checked before Device Detector, so these agents are recognized even
     * with an older detector version, and browsers never pay for a full
     * Device Detector run.
     */
    private const AI_AGENT_TOKENS = [
        'ChatGPT-User',
        'ChatGPT-Browser',
        'OAI-SearchBot',
        'GPTBot',
        'Claude-User',
        'Claude-SearchBot',
        'Claude-Web',
        'ClaudeBot',
        'anthropic-ai',
        'Perplexity-User',
        'PerplexityBot',
        'Google-CloudVertexBot',
        'Gemini-Deep-Research',
        'MistralAI-User',
        'DuckAssistBot',
        'meta-externalagent',
        'meta-externalfetcher',
        'FacebookBot',
        'Amazonbot',
        'Applebot-Extended',
        'Bytespider',
        'CCBot',
        'cohere-training-data-crawler',
        'cohere-ai',
        'Diffbot',
        'YouBot',
        'AI2Bot',
        'PhindBot',
    ];

    /**
     * Words that only appear in User-Agents of automated clients. A
     * User-Agent without any of them is treated as a browser without
     * asking Device Detector, which keeps the cost per request low.
     */
    private const AUTOMATION_PATTERN = '/bot|crawl|spider|slurp|scrap|fetch|agent|https?:|python|curl|wget|libwww|java\/|go-http|okhttp|axios|undici|headless|lighthouse|preview|monitor|archiver|scan/i';

    /** @var array<string, array{name: string, type: string}> */
    private array $cache = [];

    /**
     * @return array{name: string, type: string}
     */
    public function identify(string $userAgent): array
    {
        $userAgent = trim($userAgent);
        if (isset($this->cache[$userAgent])) {
            return $this->cache[$userAgent];
        }
        if (count($this->cache) > 100) {
            $this->cache = [];
        }
        return $this->cache[$userAgent] = $this->classify($userAgent);
    }

    /**
     * @return array{name: string, type: string}
     */
    private function classify(string $userAgent): array
    {
        if ($userAgent === '') {
            return ['name' => 'unknown', 'type' => self::TYPE_UNKNOWN];
        }

        foreach (self::AI_AGENT_TOKENS as $token) {
            if (stripos($userAgent, $token) !== false) {
                return ['name' => $token, 'type' => self::TYPE_AI];
            }
        }

        if (preg_match(self::AUTOMATION_PATTERN, $userAgent) !== 1) {
            return ['name' => 'human', 'type' => self::TYPE_HUMAN];
        }

        $deviceDetector = new DeviceDetector($userAgent);
        $deviceDetector->parse();

        if ($deviceDetector->isBot()) {
            $bot = $deviceDetector->getBot();
            $name = is_array($bot) && ($bot['name'] ?? '') !== '' ? (string)$bot['name'] : 'unknown';
            $category = is_array($bot) ? (string)($bot['category'] ?? '') : '';

            return ['name' => $name, 'type' => match (true) {
                str_starts_with($category, 'AI ') => self::TYPE_AI,
                $category === 'Search bot' => self::TYPE_SEARCH,
                str_starts_with($category, 'Feed ') => self::TYPE_FEED,
                default => self::TYPE_BOT,
            }];
        }

        // Looks automated, but Device Detector does not know it as a bot:
        // an HTTP library, a headless browser, or an agent nobody has
        // listed yet.
        $client = $deviceDetector->getClient('name');
        $name = is_string($client) && $client !== '' && $client !== DeviceDetector::UNKNOWN ? $client : 'unknown';

        return ['name' => $name, 'type' => self::TYPE_UNKNOWN];
    }
}
