<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Widgets\V13;

use B13\AiBotTracker\Service\SiteRootRepository;
use B13\AiBotTracker\Widgets\Provider\AiBotTimelineDataProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;

/**
 * v13 port of {@see \B13\AiBotTracker\Widgets\AiBotTimelineWidget}. Uses
 * the existing chartjs initializer module shipped by typo3/cms-dashboard
 * — present on both v13 and v14 — so the same Fluid template and
 * graphConfig payload apply unchanged.
 */
final class AiBotTimelineWidget extends AbstractV13ChartWidget
{
    public function __construct(
        WidgetConfigurationInterface $configuration,
        private readonly AiBotTimelineDataProvider $dataProvider,
        BackendViewFactory $backendViewFactory,
        SiteRootRepository $siteRootRepository,
        array $options = [],
    ) {
        parent::__construct($configuration, $backendViewFactory, $siteRootRepository, $options);
    }

    public function renderWidgetContent(): string
    {
        return $this->renderChartShell('Widget/AiBotTimelineWidget');
    }

    public function getEventData(): array
    {
        $days = (int)($this->options['days'] ?? 30);
        $rootPageId = $this->rootPageIdFromOptions();

        return [
            'graphConfig' => [
                'type' => 'bar',
                'options' => [
                    'maintainAspectRatio' => false,
                    'plugins' => [
                        'legend' => [
                            'display' => true,
                            'position' => 'bottom',
                        ],
                        'tooltip' => [
                            'boxPadding' => 5,
                        ],
                    ],
                    'scales' => [
                        'y' => [
                            'ticks' => [
                                'beginAtZero' => true,
                            ],
                        ],
                        'x' => [
                            'ticks' => [
                                'maxTicksLimit' => 15,
                            ],
                        ],
                    ],
                ],
                'data' => $this->dataProvider->getChartData($days, $rootPageId),
            ],
        ];
    }
}
