<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Functional\Middleware;

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Sends requests through the whole frontend middleware stack, with
 * b13/ai-bots-love-markdown installed.
 */
final class FrontendRequestTest extends FunctionalTestCase
{
    private const CHATGPT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot';
    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bots-love-markdown', 'b13/ai-bot-tracker'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1, 'pid' => 0, 'title' => 'Home', 'slug' => '/', 'is_siteroot' => 1, 'doktype' => 1, 'markdown_version' => 1,
        ]);
        $this->setUpFrontendRootPage(1, [
            'EXT:ai_bot_tracker/Tests/Functional/Fixtures/page.typoscript',
            'EXT:ai_bots_love_markdown/Configuration/Sets/ai_bots_love_markdown/setup.typoscript',
        ]);

        $path = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($path);
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.com/'",
            'dependencies:',
            '  - b13/ai-bots-love-markdown',
            '  - b13/ai-bot-tracker',
            'languages:',
            '  - languageId: 0',
            "    title: English",
            "    base: '/'",
            "    locale: 'en_US.UTF-8'",
            '',
        ]));
    }

    #[Test]
    public function htmlPageIsCountedOnce(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com/'))->withHeader('User-Agent', self::CHATGPT)
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Hello', (string)$response->getBody());
        self::assertSame([['format' => 'html', 'bot_name' => 'ChatGPT-User']], $this->countedRows());
    }

    #[Test]
    public function cachedHtmlPageIsCountedAgain(): void
    {
        $request = (new InternalRequest('https://example.com/'))->withHeader('User-Agent', self::CHATGPT);

        $this->executeFrontendSubRequest($request);
        $this->executeFrontendSubRequest($request);

        self::assertCount(2, $this->countedRows());
    }

    #[Test]
    public function markdownPageIsCountedOnceAsMarkdown(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com/ai-bots-love.md'))->withHeader('User-Agent', self::CHATGPT)
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('text/markdown', $response->getHeaderLine('Content-Type'));
        self::assertSame([['format' => 'markdown', 'bot_name' => 'ChatGPT-User']], $this->countedRows());
    }

    #[Test]
    public function markdownRequestedByAcceptHeaderIsCountedAsMarkdown(): void
    {
        $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com/'))
                ->withHeader('User-Agent', self::CHATGPT)
                ->withHeader('Accept', 'text/markdown')
        );

        self::assertSame([['format' => 'markdown', 'bot_name' => 'ChatGPT-User']], $this->countedRows());
    }

    #[Test]
    public function markdownFetchedWithABrowserUserAgentIsCounted(): void
    {
        $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com/ai-bots-love.md'))->withHeader('User-Agent', self::BROWSER)
        );

        self::assertSame([['format' => 'markdown', 'bot_name' => 'human']], $this->countedRows());
    }

    #[Test]
    public function htmlPageForABrowserIsNotCounted(): void
    {
        $this->executeFrontendSubRequest(
            (new InternalRequest('https://example.com/'))->withHeader('User-Agent', self::BROWSER)
        );

        self::assertSame([], $this->countedRows());
    }

    private function countedRows(): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME)
            ->select(['format', 'bot_name'], AiBotDatabaseStorage::TABLE_NAME)
            ->fetchAllAssociative();
    }
}
