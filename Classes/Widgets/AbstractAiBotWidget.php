<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Widgets;

use B13\AiBotTracker\Service\SiteRootRepository;
use B13\AiBotTracker\Widgets\Provider\MeasurementNoticeProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;

/**
 * Cross-version base for AI Bot Tracker dashboard widgets. Holds the
 * dependencies and helpers shared between the v14 widget surface
 * ({@see AbstractV14AiBotWidget}) and the v13 ports
 * ({@see V13\AbstractV13AiBotWidget}). Must not reference any
 * v14-only type so it can be safely autoloaded on either version.
 */
abstract class AbstractAiBotWidget
{
    public function __construct(
        protected readonly WidgetConfigurationInterface $configuration,
        protected readonly BackendViewFactory $backendViewFactory,
        protected readonly SiteRootRepository $siteRootRepository,
        protected readonly array $options = [],
    ) {}

    protected ?MeasurementNoticeProvider $measurementNoticeProvider = null;

    public function setMeasurementNoticeProvider(MeasurementNoticeProvider $measurementNoticeProvider): void
    {
        $this->measurementNoticeProvider = $measurementNoticeProvider;
    }

    /**
     * Everything the shared widget footer needs: the site line and the
     * notes on what the numbers do not cover.
     *
     * @return array{siteInfo: array{name: string, uid: int}|null, hasMultipleSites: bool, measurement: array<string, mixed>|null}
     */
    protected function resolveFooterContext(?int $rootPageId): array
    {
        $days = (int)($this->options['days'] ?? 30);
        return [
            ...$this->resolveSiteContext($rootPageId),
            'measurement' => $this->measurementNoticeProvider?->getNotices($days, $rootPageId),
        ];
    }

    /**
     * @return array{siteInfo: array{name: string, uid: int}|null, hasMultipleSites: bool}
     */
    protected function resolveSiteContext(?int $rootPageId): array
    {
        $siteRoots = $this->siteRootRepository->getSiteRoots();
        $hasMultipleSites = count($siteRoots) > 1;
        $siteInfo = null;

        if ($rootPageId !== null && $rootPageId > 0) {
            foreach ($siteRoots as $siteRoot) {
                if ((int)$siteRoot['uid'] === $rootPageId) {
                    $siteInfo = ['name' => $siteRoot['title'], 'uid' => (int)$siteRoot['uid']];
                    break;
                }
            }
        }

        return ['siteInfo' => $siteInfo, 'hasMultipleSites' => $hasMultipleSites];
    }

    protected function rootPageIdFromOptions(): ?int
    {
        return isset($this->options['rootPageId']) ? (int)$this->options['rootPageId'] : null;
    }

    /**
     * Returns an enum suitable for a siteRoot SettingDefinition, or null
     * when there is at most one site root and a picker is pointless.
     *
     * @return array<int, string>|null
     */
    protected function buildSiteRootEnum(): ?array
    {
        $siteRoots = $this->siteRootRepository->getSiteRoots();
        if (count($siteRoots) <= 1) {
            return null;
        }

        $enum = [0 => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.allSites'];
        foreach ($siteRoots as $siteRoot) {
            $enum[(int)$siteRoot['uid']] = $siteRoot['title'] . ' [' . $siteRoot['uid'] . ']';
        }

        return $enum;
    }
}
