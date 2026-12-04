<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Middleware;

use B13\AiBotTracker\Service\AiBotRecorder;
use B13\AiBotTracker\Service\BotIdentifier;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Counts HTML pages delivered to bots.
 *
 * Most AI agents fetch the regular HTML page, not a Markdown version. A
 * tracking pixel never sees them, because they neither run JavaScript nor
 * load images, so they are counted here, on the server, after the page
 * has been rendered. Runs before the page cache, so cached pages count too.
 * A cache in front of TYPO3 (CDN, reverse proxy) still answers repeated
 * requests without TYPO3 seeing them.
 */
final class AiBotTrackingMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const DEFAULT_BOT_TYPES = BotIdentifier::TYPE_AI . ',' . BotIdentifier::TYPE_UNKNOWN;

    public function __construct(
        private readonly BotIdentifier $botIdentifier,
        private readonly AiBotRecorder $recorder,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        try {
            $this->track($request, $response);
        } catch (\Throwable $e) {
            // Counting must never break page delivery.
            $this->logger?->error('Could not count an HTML page delivered to a bot', ['exception' => $e]);
        }

        return $response;
    }

    private function track(ServerRequestInterface $request, ResponseInterface $response): void
    {
        if ($request->getMethod() !== 'GET' || $response->getStatusCode() !== 200) {
            return;
        }
        // Markdown responses are counted by AiBotTrackingListener.
        if (!str_contains(strtolower($response->getHeaderLine('Content-Type')), 'text/html')) {
            return;
        }

        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        if (!$site instanceof Site || !$routing instanceof PageArguments || $routing->getPageId() <= 0) {
            return;
        }

        $settings = $site->getSettings();
        if (!(bool)$settings->get('ai_bot_tracker.html.enabled', true)) {
            return;
        }

        $bot = $this->botIdentifier->identify($request->getHeaderLine('User-Agent'));
        if ($bot['type'] === BotIdentifier::TYPE_HUMAN) {
            return;
        }

        $types = GeneralUtility::trimExplode(',', (string)$settings->get('ai_bot_tracker.html.botTypes', self::DEFAULT_BOT_TYPES), true);
        if (!in_array($bot['type'], $types, true)) {
            return;
        }

        $this->recorder->record($request, $routing->getPageId(), (int)$routing->getPageType(), $bot, AiBotRecorder::FORMAT_HTML);
    }
}
