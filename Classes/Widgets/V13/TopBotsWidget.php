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
use B13\AiBotTracker\Widgets\Provider\TopBotsDataProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;

/**
 * v13 port of {@see \B13\AiBotTracker\Widgets\TopBotsWidget}. v13's
 * widget API has no per-widget settings UI — siteRoot is taken from
 * $options['rootPageId'] at service registration time.
 */
final class TopBotsWidget extends AbstractV13AiBotWidget
{
    public function __construct(
        WidgetConfigurationInterface $configuration,
        private readonly TopBotsDataProvider $dataProvider,
        BackendViewFactory $backendViewFactory,
        SiteRootRepository $siteRootRepository,
        array $options = [],
    ) {
        parent::__construct($configuration, $backendViewFactory, $siteRootRepository, $options);
    }

    public function renderWidgetContent(): string
    {
        $days = (int)($this->options['days'] ?? 30);
        $limit = (int)($this->options['limit'] ?? 10);
        $rootPageId = $this->rootPageIdFromOptions();
        $siteContext = $this->resolveSiteContext($rootPageId);

        $view = $this->backendViewFactory->create($this->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'bots' => $this->dataProvider->getTopBots($days, $limit, $rootPageId),
            'options' => $this->options,
            'configuration' => $this->configuration,
            'days' => $days,
            ...$siteContext,
        ]);

        return $view->render('Widget/TopBotsWidget');
    }
}
