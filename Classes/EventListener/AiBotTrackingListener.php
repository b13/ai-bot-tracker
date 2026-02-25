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

use B13\AiBotsLoveMarkdown\Event\AfterMarkdownConversionEvent;
use B13\AiBotsLoveMarkdown\MarkdownPageType;
use B13\AiBotTracker\Service\BotIdentifier;
use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use B13\ViewTracker\DTO\TrackingData;
use B13\ViewTracker\Event\EnrichTrackingDataEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener]
final class AiBotTrackingListener
{
    public function __construct(
        private readonly AiBotDatabaseStorage $storage,
        private readonly BotIdentifier $botIdentifier,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    public function __invoke(AfterMarkdownConversionEvent $event): void
    {
        $request = $event->request;
        $pageInformation = $event->pageInformation;
        $pageId = $pageInformation?->getPageRecord()['uid'] ?? 0;

        if ($pageId === 0) {
            return;
        }

        // Identify the bot from User-Agent
        $userAgent = $request->getHeaderLine('User-Agent');
        $botInfo = $this->botIdentifier->identify($userAgent);

        // Create TrackingData for enrichment (country via CDN/GeoIP)
        $trackingData = new TrackingData($pageId, MarkdownPageType::TYPE_NUM);
        $trackingData->language = $this->parseLanguage(
            $request->getHeaderLine('Accept-Language')
        );

        // Dispatch enrichment event — CDN/GeoIP listeners fill country
        $this->eventDispatcher->dispatch(
            new EnrichTrackingDataEvent($trackingData, $request)
        );
        // We intentionally ignore skipTracking — tracking AI bots IS our purpose

        // Write tracking row
        $this->storage->addView(
            pageId: $pageId,
            botName: $botInfo['name'],
            botType: $botInfo['type'],
            language: $trackingData->language,
            country: $trackingData->country,
        );
    }

    private function parseLanguage(string $header): string
    {
        if ($header === '') {
            return '';
        }
        $parts = explode(',', $header);
        $primary = trim(explode(';', $parts[0])[0]);
        return strtolower(substr($primary, 0, 2));
    }
}
