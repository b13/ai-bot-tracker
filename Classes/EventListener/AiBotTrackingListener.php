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
use B13\AiBotTracker\Service\AiBotRecorder;
use B13\AiBotTracker\Service\BotIdentifier;
use TYPO3\CMS\Core\Routing\PageArguments;

/**
 * Counts every Markdown delivery of b13/ai-bots-love-markdown, whoever asks
 * for it. A Markdown request from a client that presents itself as a
 * browser is counted as "human" on purpose: such contradictions are part of
 * what the numbers are meant to show.
 *
 * Registered in Configuration/Services.php, only when the Markdown
 * extension is installed.
 */
final class AiBotTrackingListener
{
    public function __construct(
        private readonly AiBotRecorder $recorder,
        private readonly BotIdentifier $botIdentifier,
    ) {}

    public function __invoke(AfterMarkdownConversionEvent $event): void
    {
        $request = $event->request;
        $pageId = (int)($event->pageInformation?->getPageRecord()['uid'] ?? 0);
        if ($pageId === 0) {
            return;
        }

        $routing = $request->getAttribute('routing');
        $pageType = $routing instanceof PageArguments ? (int)$routing->getPageType() : MarkdownPageType::TYPE_NUM;

        $this->recorder->record(
            $request,
            $pageId,
            $pageType,
            $this->botIdentifier->identify($request->getHeaderLine('User-Agent')),
            AiBotRecorder::FORMAT_MARKDOWN,
        );
    }
}
