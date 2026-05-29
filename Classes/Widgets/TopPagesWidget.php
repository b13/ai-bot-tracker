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
use B13\AiBotTracker\Widgets\Provider\TopPagesDataProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

final class TopPagesWidget extends AbstractV14AiBotWidget
{
    public function __construct(
        WidgetConfigurationInterface $configuration,
        private readonly TopPagesDataProvider $dataProvider,
        BackendViewFactory $backendViewFactory,
        SiteRootRepository $siteRootRepository,
        array $options = [],
    ) {
        parent::__construct($configuration, $backendViewFactory, $siteRootRepository, $options);
    }

    public function renderWidget(WidgetContext $context): WidgetResult
    {
        $days = (int)($this->options['days'] ?? 30);
        $limit = (int)($this->options['limit'] ?? 10);
        $rootPageId = $this->resolveRootPageId($context);
        $siteContext = $this->resolveSiteContext($rootPageId);

        $view = $this->backendViewFactory->create($context->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'pages' => $this->dataProvider->getTopPages($days, $limit, $rootPageId),
            'options' => $this->options,
            'configuration' => $this->configuration,
            'days' => $days,
            ...$siteContext,
        ]);

        return new WidgetResult(
            content: $view->render('Widget/TopPagesWidget'),
            refreshable: true,
        );
    }
}
