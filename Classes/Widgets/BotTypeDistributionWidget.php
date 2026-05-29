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
use B13\AiBotTracker\Widgets\Provider\BotDimensionDataProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

final class BotTypeDistributionWidget extends AbstractV14ChartWidget
{
    public function __construct(
        WidgetConfigurationInterface $configuration,
        private readonly BotDimensionDataProvider $dataProvider,
        BackendViewFactory $backendViewFactory,
        SiteRootRepository $siteRootRepository,
        array $options = [],
    ) {
        parent::__construct($configuration, $backendViewFactory, $siteRootRepository, $options);
    }

    public function renderWidget(WidgetContext $context): WidgetResult
    {
        return $this->renderChartShell($context, 'Widget/BotTypeDistributionWidget');
    }

    public function getEventData(): array
    {
        $days = (int)($this->options['days'] ?? 30);
        $dimension = (string)($this->options['dimension'] ?? 'bot_type');
        $rootPageId = $this->resolveRootPageId($this->context);

        return $this->buildDoughnutEventData(
            $this->dataProvider->getChartData($dimension, $days, $rootPageId),
        );
    }
}
