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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FooterPartialTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    #[Test]
    public function rendersAllNotices(): void
    {
        $html = $this->render([
            'total' => 40,
            'unidentifiedPercent' => 30,
            'previousUnidentifiedPercent' => 10,
            'unidentifiedSpike' => true,
            'cdn' => 'cloudflare',
            'cdnLabel' => 'Cloudflare',
            'cdnLowerBound' => true,
        ]);

        self::assertStringContainsString('Lower bound: Cloudflare cache not counted', $html);
        self::assertStringContainsString('title="Lower bound: requests come through Cloudflare.', $html);
        self::assertStringContainsString('href="https://github.com/b13/ai-bot-tracker/blob/main/Documentation/WhatTheNumbersMean.md#counting-behind-a-cdn"', $html);
        self::assertStringContainsString('30 % not identified', $html);
        self::assertStringContainsString('(up from 10 %)', $html);
        self::assertStringContainsString('Fetched, not necessarily used', $html);
    }

    #[Test]
    public function quietPeriodShowsOnlyTheGeneralNote(): void
    {
        $html = $this->render([
            'total' => 0,
            'unidentifiedPercent' => 0,
            'previousUnidentifiedPercent' => null,
            'unidentifiedSpike' => false,
            'cdn' => '',
            'cdnLabel' => '',
            'cdnLowerBound' => false,
        ]);

        self::assertStringNotContainsString('data-ai-bot-tracker-notice="cdn"', $html);
        self::assertStringNotContainsString('data-ai-bot-tracker-notice="unidentified"', $html);
        self::assertStringContainsString('Fetched, not necessarily used', $html);
    }

    #[Test]
    public function germanLabelsAreAvailable(): void
    {
        $languageService = $this->get(LanguageServiceFactory::class)->create('de');
        $prefix = 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.footer.';

        self::assertStringStartsWith('Untergrenze: Die Abrufe laufen über %s.', $languageService->sL($prefix . 'cdnLowerBound'));
        self::assertStringStartsWith('Nicht einzuordnen: %s %% der Abrufe', $languageService->sL($prefix . 'unidentified'));
        self::assertStringStartsWith('Abgerufen heißt nicht verwendet', $languageService->sL($prefix . 'fetchedNotUsed'));
        self::assertSame('Untergrenze: %s-Cache nicht gezählt', $languageService->sL($prefix . 'cdnLowerBound.short'));
    }

    private function render(array $measurement): string
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $view = $this->get(ViewFactoryInterface::class)->create(new ViewFactoryData(
            partialRootPaths: ['EXT:ai_bot_tracker/Resources/Private/Partials/'],
            templatePathAndFilename: 'EXT:ai_bot_tracker/Tests/Functional/Fixtures/Templates/Footer.html',
        ));
        $view->assignMultiple([
            'siteInfo' => null,
            'hasMultipleSites' => false,
            'measurement' => $measurement,
        ]);
        return preg_replace('/\s+/', ' ', $view->render());
    }
}
