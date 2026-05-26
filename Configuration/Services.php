<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

use B13\AiBotTracker\Service\SiteRootRepository;
use B13\AiBotTracker\Widgets\AiBotTimelineWidget;
use B13\AiBotTracker\Widgets\BotTypeDistributionWidget;
use B13\AiBotTracker\Widgets\CountryDistributionWidget;
use B13\AiBotTracker\Widgets\Provider\AiBotTimelineDataProvider;
use B13\AiBotTracker\Widgets\Provider\BotDimensionDataProvider;
use B13\AiBotTracker\Widgets\Provider\TopBotsDataProvider;
use B13\AiBotTracker\Widgets\Provider\TopPagesDataProvider;
use B13\AiBotTracker\Widgets\SinglePageAiBotWidget;
use B13\AiBotTracker\Widgets\TopBotsWidget;
use B13\AiBotTracker\Widgets\TopPagesWidget;
use B13\AiBotTracker\Widgets\V13\AiBotTimelineWidget as V13AiBotTimelineWidget;
use B13\AiBotTracker\Widgets\V13\TopBotsWidget as V13TopBotsWidget;
use B13\AiBotTracker\Widgets\V13\TopPagesWidget as V13TopPagesWidget;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Dashboard\WidgetRegistry;
use TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface;

return function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder) {
    $services = $configurator->services();

    $widgetRegistryAvailable = $containerBuilder->hasDefinition(WidgetRegistry::class)
        || $containerBuilder->hasAlias(WidgetRegistry::class);

    if (!$widgetRegistryAvailable) {
        return;
    }

    // Data providers are version-agnostic and used by both the v14 widgets in
    // Classes/Widgets/ and the v13 ports in Classes/Widgets/V13/.
    $services->set(TopBotsDataProvider::class)
        ->arg('$connectionPool', new Reference(ConnectionPool::class));

    $services->set(BotDimensionDataProvider::class)
        ->arg('$connectionPool', new Reference(ConnectionPool::class));

    $services->set(AiBotTimelineDataProvider::class)
        ->arg('$connectionPool', new Reference(ConnectionPool::class));

    if (interface_exists(WidgetRendererInterface::class)) {
        // TYPO3 v14 widget surface — full set of 11 widgets with per-widget settings UI.

        // Widget: Top AI Bots - Last 7 Days
        $services->set('dashboard.widget.aibottracker.topBotsLast7Days')
            ->class(TopBotsWidget::class)
            ->arg('$dataProvider', new Reference(TopBotsDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topBotsLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast7Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget: Top AI Bots - Last 30 Days
        $services->set('dashboard.widget.aibottracker.topBotsLast30Days')
            ->class(TopBotsWidget::class)
            ->arg('$dataProvider', new Reference(TopBotsDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topBotsLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast30Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget: Top Pages for AI - Last 7 Days
        $services->set('dashboard.widget.aibottracker.topPagesLast7Days')
            ->class(TopPagesWidget::class)
            ->arg('$dataProvider', new Reference(TopPagesDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topPagesLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast7Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget: Top Pages for AI - Last 30 Days
        $services->set('dashboard.widget.aibottracker.topPagesLast30Days')
            ->class(TopPagesWidget::class)
            ->arg('$dataProvider', new Reference(TopPagesDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topPagesLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast30Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget: AI Hits Timeline - Last 7 Days
        $services->set('dashboard.widget.aibottracker.timelineLast7Days')
            ->class(AiBotTimelineWidget::class)
            ->arg('$dataProvider', new Reference(AiBotTimelineDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-timelineLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast7Days.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: AI Hits Timeline - Last 30 Days
        $services->set('dashboard.widget.aibottracker.timelineLast30Days')
            ->class(AiBotTimelineWidget::class)
            ->arg('$dataProvider', new Reference(AiBotTimelineDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-timelineLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast30Days.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: Bot Type Distribution - Last 7 Days
        $services->set('dashboard.widget.aibottracker.botTypeLast7Days')
            ->class(BotTypeDistributionWidget::class)
            ->arg('$dataProvider', new Reference(BotDimensionDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
                'dimension' => 'bot_type',
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-botTypeLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.botTypeLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.botTypeLast7Days.description',
                'iconIdentifier' => 'content-widget-chart-pie',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: Bot Type Distribution - Last 30 Days
        $services->set('dashboard.widget.aibottracker.botTypeLast30Days')
            ->class(BotTypeDistributionWidget::class)
            ->arg('$dataProvider', new Reference(BotDimensionDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
                'dimension' => 'bot_type',
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-botTypeLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.botTypeLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.botTypeLast30Days.description',
                'iconIdentifier' => 'content-widget-chart-pie',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: Country Distribution - Last 7 Days
        $services->set('dashboard.widget.aibottracker.countryLast7Days')
            ->class(CountryDistributionWidget::class)
            ->arg('$dataProvider', new Reference(BotDimensionDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-countryLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.countryLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.countryLast7Days.description',
                'iconIdentifier' => 'content-widget-chart-pie',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: Country Distribution - Last 30 Days
        $services->set('dashboard.widget.aibottracker.countryLast30Days')
            ->class(CountryDistributionWidget::class)
            ->arg('$dataProvider', new Reference(BotDimensionDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-countryLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.countryLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.countryLast30Days.description',
                'iconIdentifier' => 'content-widget-chart-pie',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget: Single Page AI Tracker
        $services->set('dashboard.widget.aibottracker.singlePageTracker')
            ->class(SinglePageAiBotWidget::class)
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$connectionPool', new Reference(ConnectionPool::class))
            ->arg('$options', [
                'days' => 7,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-singlePageTracker',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height' => 'large',
                'width' => 'medium',
            ]);
    } else {
        // TYPO3 v13 fallback widget surface — ports of TopBots, TopPages, and AiBotTimeline only.
        // The four remaining v14 widgets (BotType / Country distribution, SinglePage) are not
        // ported because their value either overlaps with the ported set or relies on the
        // per-widget settings UI that does not exist in v13. siteRoot can still be pinned per
        // widget instance via the $options['rootPageId'] constructor argument.

        // Widget (v13): Top AI Bots - Last 7 Days
        $services->set('dashboard.widget.aibottracker.topBotsLast7Days')
            ->class(V13TopBotsWidget::class)
            ->arg('$dataProvider', new Reference(TopBotsDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topBotsLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast7Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget (v13): Top AI Bots - Last 30 Days
        $services->set('dashboard.widget.aibottracker.topBotsLast30Days')
            ->class(V13TopBotsWidget::class)
            ->arg('$dataProvider', new Reference(TopBotsDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topBotsLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topBotsLast30Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget (v13): Top Pages for AI - Last 7 Days
        $services->set('dashboard.widget.aibottracker.topPagesLast7Days')
            ->class(V13TopPagesWidget::class)
            ->arg('$dataProvider', new Reference(TopPagesDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topPagesLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast7Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget (v13): Top Pages for AI - Last 30 Days
        $services->set('dashboard.widget.aibottracker.topPagesLast30Days')
            ->class(V13TopPagesWidget::class)
            ->arg('$dataProvider', new Reference(TopPagesDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
                'limit' => 10,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-topPagesLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.topPagesLast30Days.description',
                'iconIdentifier' => 'content-widget-list',
                'height' => 'medium',
                'width' => 'small',
            ]);

        // Widget (v13): AI Hits Timeline - Last 7 Days
        $services->set('dashboard.widget.aibottracker.timelineLast7Days')
            ->class(V13AiBotTimelineWidget::class)
            ->arg('$dataProvider', new Reference(AiBotTimelineDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 7,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-timelineLast7Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast7Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast7Days.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height' => 'medium',
                'width' => 'medium',
            ]);

        // Widget (v13): AI Hits Timeline - Last 30 Days
        $services->set('dashboard.widget.aibottracker.timelineLast30Days')
            ->class(V13AiBotTimelineWidget::class)
            ->arg('$dataProvider', new Reference(AiBotTimelineDataProvider::class))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', [
                'days' => 30,
            ])
            ->tag('dashboard.widget', [
                'identifier' => 'aibottracker-timelineLast30Days',
                'groupNames' => 'aibottracker',
                'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast30Days.title',
                'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.timelineLast30Days.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height' => 'medium',
                'width' => 'medium',
            ]);
    }
};
