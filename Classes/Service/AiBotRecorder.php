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

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Event\EnrichTrackingDataEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Writes one tracking row for a page delivered to a bot, in HTML or in
 * Markdown.
 */
class AiBotRecorder
{
    public const FORMAT_HTML = 'html';
    public const FORMAT_MARKDOWN = 'markdown';

    public function __construct(
        private readonly AiBotDatabaseStorage $storage,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CdnDetector $cdnDetector,
    ) {}

    /**
     * @param array{name: string, type: string} $bot
     */
    public function record(ServerRequestInterface $request, int $pageId, int $pageType, array $bot, string $format): void
    {
        $trackingData = new TrackingData($pageId, $pageType);
        $trackingData->language = $this->parseLanguage($request->getHeaderLine('Accept-Language'));

        // Country listeners of View Tracker (CDN header, GeoIP) fill in the
        // country. skipTracking is ignored on purpose: View Tracker sets it
        // for bots, and bots are what this extension counts.
        $this->eventDispatcher->dispatch(new EnrichTrackingDataEvent($trackingData, $request));

        $this->storage->addView(
            pageId: $pageId,
            botName: $bot['name'],
            botType: $bot['type'],
            language: $trackingData->language,
            country: $trackingData->country,
            format: $format,
            cdn: $this->cdnDetector->detect($request),
        );
    }

    private function parseLanguage(string $header): string
    {
        $primary = trim(explode(';', explode(',', $header)[0])[0]);
        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{1,8})*$/i', $primary) !== 1) {
            return '';
        }
        return strtolower(substr($primary, 0, 2));
    }
}
