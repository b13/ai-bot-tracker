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

use B13\AiBotTracker\Middleware\AiBotTrackingMiddleware;
use B13\AiBotTracker\Service\AiBotRecorder;
use B13\AiBotTracker\Service\BotIdentifier;
use B13\AiBotTracker\Service\CdnDetector;
use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use B13\ViewTracker\Event\EnrichTrackingDataEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AiBotTrackingMiddlewareTest extends FunctionalTestCase
{
    private const CHATGPT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot';
    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    /** @var list<callable(EnrichTrackingDataEvent): void> */
    private array $listeners = [];

    #[Test]
    public function htmlPageFetchedByAnAiAgentIsCounted(): void
    {
        $this->process($this->request(self::CHATGPT)->withHeader('Accept-Language', 'de-DE,de;q=0.9'));

        $rows = $this->countedRows();
        self::assertCount(1, $rows);
        self::assertSame(12, (int)$rows[0]['page']);
        self::assertSame('ChatGPT-User', $rows[0]['bot_name']);
        self::assertSame(BotIdentifier::TYPE_AI, $rows[0]['bot_type']);
        self::assertSame(AiBotRecorder::FORMAT_HTML, $rows[0]['format']);
        self::assertSame('de', $rows[0]['language']);
        self::assertSame('', $rows[0]['cdn']);
        self::assertEqualsWithDelta(time(), (int)$rows[0]['timestamp'], 5);
    }

    #[Test]
    public function unidentifiedAutomatedClientIsCounted(): void
    {
        $this->process($this->request('python-requests/2.32.3'));

        $rows = $this->countedRows();
        self::assertCount(1, $rows);
        self::assertSame(BotIdentifier::TYPE_UNKNOWN, $rows[0]['bot_type']);
    }

    public static function notCountedByDefaultProvider(): \Generator
    {
        yield 'browser' => [self::BROWSER];
        yield 'search engine' => [self::GOOGLEBOT];
        yield 'SEO crawler' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'];
    }

    #[Test]
    #[DataProvider('notCountedByDefaultProvider')]
    public function otherClientsAreNotCountedByDefault(string $userAgent): void
    {
        $this->process($this->request($userAgent));

        self::assertSame([], $this->countedRows());
    }

    #[Test]
    public function countedBotTypesFollowSiteSetting(): void
    {
        $site = $this->site(['ai_bot_tracker' => ['html' => ['botTypes' => 'search_engine']]]);

        $this->process($this->request(self::GOOGLEBOT, $site));
        $this->process($this->request(self::CHATGPT, $site));

        $rows = $this->countedRows();
        self::assertCount(1, $rows);
        self::assertSame(BotIdentifier::TYPE_SEARCH, $rows[0]['bot_type']);
    }

    #[Test]
    public function htmlCountingCanBeSwitchedOff(): void
    {
        $this->process($this->request(self::CHATGPT, $this->site(['ai_bot_tracker' => ['html' => ['enabled' => false]]])));

        self::assertSame([], $this->countedRows());
    }

    public static function notCountedResponseProvider(): \Generator
    {
        yield 'Markdown, counted by the listener' => [new Response('php://temp', 200, ['Content-Type' => 'text/markdown; charset=utf-8'])];
        yield 'JSON' => [new JsonResponse([])];
        yield 'redirect' => [new RedirectResponse('https://example.com/other')];
        yield 'not found' => [new HtmlResponse('not found', 404)];
    }

    #[Test]
    #[DataProvider('notCountedResponseProvider')]
    public function onlySuccessfulHtmlResponsesAreCounted(ResponseInterface $response): void
    {
        $this->process($this->request(self::CHATGPT), $response);

        self::assertSame([], $this->countedRows());
    }

    #[Test]
    public function postRequestIsNotCounted(): void
    {
        $this->process($this->request(self::CHATGPT)->withMethod('POST'));

        self::assertSame([], $this->countedRows());
    }

    #[Test]
    public function requestWithoutResolvedPageIsNotCounted(): void
    {
        $this->process($this->request(self::CHATGPT)->withoutAttribute('routing'));

        self::assertSame([], $this->countedRows());
    }

    #[Test]
    public function countryListenersOfViewTrackerAreUsed(): void
    {
        $this->listeners[] = static function (EnrichTrackingDataEvent $event): void {
            $event->trackingData->country = 'DE';
            $event->trackingData->skipTracking = true;
        };

        $this->process($this->request(self::CHATGPT));

        $rows = $this->countedRows();
        self::assertCount(1, $rows);
        self::assertSame('DE', $rows[0]['country']);
    }

    #[Test]
    public function cdnInFrontOfTheSiteIsRecorded(): void
    {
        $this->process($this->request(self::CHATGPT)->withHeader('CF-Ray', '8f1c2d3e4f5a6b7c-FRA'));

        $rows = $this->countedRows();
        self::assertCount(1, $rows);
        self::assertSame('cloudflare', $rows[0]['cdn']);
    }

    #[Test]
    public function failingStorageDoesNotBreakThePage(): void
    {
        $this->getConnectionPool()->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME)
            ->executeStatement('DROP TABLE ' . AiBotDatabaseStorage::TABLE_NAME);

        $response = $this->process($this->request(self::CHATGPT));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('page', (string)$response->getBody());
    }

    private function process(ServerRequestInterface $request, ?ResponseInterface $response = null): ResponseInterface
    {
        $eventDispatcher = new class ($this->listeners) implements EventDispatcherInterface {
            public function __construct(private readonly array $listeners) {}

            public function dispatch(object $event): object
            {
                foreach ($this->listeners as $listener) {
                    $listener($event);
                }
                return $event;
            }
        };
        $handler = new class ($response ?? new HtmlResponse('page')) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
        $subject = new AiBotTrackingMiddleware(
            new BotIdentifier(),
            new AiBotRecorder($this->get(AiBotDatabaseStorage::class), $eventDispatcher, new CdnDetector()),
        );
        return $subject->process($request, $handler);
    }

    private function request(string $userAgent, ?Site $site = null): ServerRequestInterface
    {
        return (new ServerRequest('https://example.com/page', 'GET', 'php://input', ['User-Agent' => $userAgent]))
            ->withAttribute('site', $site ?? $this->site())
            ->withAttribute('routing', new PageArguments(12, '0', []));
    }

    private function site(array $settings = []): Site
    {
        return new Site('main', 1, ['base' => 'https://example.com/', 'settings' => $settings]);
    }

    private function countedRows(): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable(AiBotDatabaseStorage::TABLE_NAME)
            ->select(['*'], AiBotDatabaseStorage::TABLE_NAME)
            ->fetchAllAssociative();
    }
}
