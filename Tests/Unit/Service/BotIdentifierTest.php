<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Unit\Service;

use B13\AiBotTracker\Service\BotIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BotIdentifierTest extends UnitTestCase
{
    public static function userAgentProvider(): \Generator
    {
        yield 'ChatGPT user fetch' => [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot',
            'ChatGPT-User', BotIdentifier::TYPE_AI,
        ];
        yield 'GPTBot' => [
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot',
            'GPTBot', BotIdentifier::TYPE_AI,
        ];
        yield 'OpenAI search' => ['Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)', 'OAI-SearchBot', BotIdentifier::TYPE_AI];
        yield 'ClaudeBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)', 'ClaudeBot', BotIdentifier::TYPE_AI];
        yield 'Claude user fetch' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)', 'Claude-User', BotIdentifier::TYPE_AI];
        yield 'Perplexity user fetch' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)', 'Perplexity-User', BotIdentifier::TYPE_AI];
        yield 'PerplexityBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)', 'PerplexityBot', BotIdentifier::TYPE_AI];
        yield 'Meta, lower case' => ['meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)', 'meta-externalagent', BotIdentifier::TYPE_AI];
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Googlebot', BotIdentifier::TYPE_SEARCH];
        yield 'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', 'BingBot', BotIdentifier::TYPE_SEARCH];
        yield 'SEO crawler' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', 'aHrefs Bot', BotIdentifier::TYPE_BOT];
        yield 'empty' => ['', 'unknown', BotIdentifier::TYPE_UNKNOWN];
        yield 'HTTP library' => ['python-requests/2.32.3', 'Python Requests', BotIdentifier::TYPE_UNKNOWN];
        yield 'curl' => ['curl/8.7.1', 'curl', BotIdentifier::TYPE_UNKNOWN];
        yield 'unknown agent' => ['SomeNewAgent/0.1', 'unknown', BotIdentifier::TYPE_UNKNOWN];
        yield 'Chrome' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'human', BotIdentifier::TYPE_HUMAN,
        ];
        yield 'Firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0', 'human', BotIdentifier::TYPE_HUMAN];
        yield 'Safari on iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
            'human', BotIdentifier::TYPE_HUMAN,
        ];
    }

    #[Test]
    #[DataProvider('userAgentProvider')]
    public function userAgentIsClassified(string $userAgent, string $expectedName, string $expectedType): void
    {
        self::assertSame(['name' => $expectedName, 'type' => $expectedType], (new BotIdentifier())->identify($userAgent));
    }

    #[Test]
    public function repeatedUserAgentGivesTheSameResult(): void
    {
        $subject = new BotIdentifier();
        $userAgent = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        self::assertSame($subject->identify($userAgent), $subject->identify($userAgent));
    }
}
