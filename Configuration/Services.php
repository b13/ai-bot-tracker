<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

use B13\AiBotsLoveMarkdown\Event\AfterMarkdownConversionEvent;
use B13\AiBotTracker\EventListener\AiBotTrackingListener;
use B13\AiBotTracker\Service\SiteRootRepository;
use B13\AiBotTracker\Widgets\AiBotTimelineWidget;
use B13\AiBotTracker\Widgets\BotTypeDistributionWidget;
use B13\AiBotTracker\Widgets\CountryDistributionWidget;
use B13\AiBotTracker\Widgets\Provider\AiBotTimelineDataProvider;
use B13\AiBotTracker\Widgets\Provider\BotDimensionDataProvider;
use B13\AiBotTracker\Widgets\Provider\MeasurementNoticeProvider;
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
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Dashboard\WidgetRegistry;
use TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface;

return function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder) {
    $services = $configurator->services();

    // Markdown deliveries are counted only when b13/ai-bots-love-markdown
    // is installed. Without it, the listener would point at an event class
    // that does not exist.
    if (class_exists(AfterMarkdownConversionEvent::class)) {
        $services->set(AiBotTrackingListener::class)
            ->autowire()
            ->tag('event.listener', [
                'identifier' => 'b13-ai-bot-tracker/markdown-delivery',
                'event' => AfterMarkdownConversionEvent::class,
            ]);
    }

    $widgetRegistryAvailable = $containerBuilder->hasDefinition(WidgetRegistry::class)
        || $containerBuilder->hasAlias(WidgetRegistry::class);

    if (!$widgetRegistryAvailable) {
        return;
    }

    // Data providers — version-agnostic, used by both the v14 widgets in
    // Classes/Widgets/ and the v13 ports in Classes/Widgets/V13/.
    foreach ([TopBotsDataProvider::class, BotDimensionDataProvider::class, AiBotTimelineDataProvider::class] as $provider) {
        $services->set($provider)
            ->arg('$connectionPool', new Reference(ConnectionPool::class));
    }
    $services->set(MeasurementNoticeProvider::class)
        ->arg('$dimensionDataProvider', new Reference(BotDimensionDataProvider::class))
        ->arg('$siteFinder', new Reference(SiteFinder::class));

    // Widget registration table. The v14/v13 difference is the widget class
    // reference — every other field (icon, tile size, data provider, $options)
    // is identical across the two surfaces.
    //
    // v13 entries are null where no v13 port exists: BotType / Country
    // distribution depend on the per-widget settings UI v13 lacks, and
    // SinglePageAiBotWidget has a different constructor signature and is
    // registered explicitly below.
    $widgets = [
        [
            'identifier'   => 'topBotsLast7Days',
            'classV14'     => TopBotsWidget::class,
            'classV13'     => V13TopBotsWidget::class,
            'dataProvider' => TopBotsDataProvider::class,
            'options'      => ['days' => 7, 'limit' => 10],
            'icon'         => 'content-widget-list',
            'height'       => 'medium',
            'width'        => 'small',
        ],
        [
            'identifier'   => 'topBotsLast30Days',
            'classV14'     => TopBotsWidget::class,
            'classV13'     => V13TopBotsWidget::class,
            'dataProvider' => TopBotsDataProvider::class,
            'options'      => ['days' => 30, 'limit' => 10],
            'icon'         => 'content-widget-list',
            'height'       => 'medium',
            'width'        => 'small',
        ],
        [
            'identifier'   => 'topPagesLast7Days',
            'classV14'     => TopPagesWidget::class,
            'classV13'     => V13TopPagesWidget::class,
            'dataProvider' => TopPagesDataProvider::class,
            'options'      => ['days' => 7, 'limit' => 10],
            'icon'         => 'content-widget-list',
            'height'       => 'medium',
            'width'        => 'small',
        ],
        [
            'identifier'   => 'topPagesLast30Days',
            'classV14'     => TopPagesWidget::class,
            'classV13'     => V13TopPagesWidget::class,
            'dataProvider' => TopPagesDataProvider::class,
            'options'      => ['days' => 30, 'limit' => 10],
            'icon'         => 'content-widget-list',
            'height'       => 'medium',
            'width'        => 'small',
        ],
        [
            'identifier'   => 'timelineLast7Days',
            'classV14'     => AiBotTimelineWidget::class,
            'classV13'     => V13AiBotTimelineWidget::class,
            'dataProvider' => AiBotTimelineDataProvider::class,
            'options'      => ['days' => 7],
            'icon'         => 'content-widget-chart-bar',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'timelineLast30Days',
            'classV14'     => AiBotTimelineWidget::class,
            'classV13'     => V13AiBotTimelineWidget::class,
            'dataProvider' => AiBotTimelineDataProvider::class,
            'options'      => ['days' => 30],
            'icon'         => 'content-widget-chart-bar',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'botTypeLast7Days',
            'classV14'     => BotTypeDistributionWidget::class,
            'classV13'     => null,
            'dataProvider' => BotDimensionDataProvider::class,
            'options'      => ['days' => 7, 'dimension' => 'bot_type'],
            'icon'         => 'content-widget-chart-pie',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'botTypeLast30Days',
            'classV14'     => BotTypeDistributionWidget::class,
            'classV13'     => null,
            'dataProvider' => BotDimensionDataProvider::class,
            'options'      => ['days' => 30, 'dimension' => 'bot_type'],
            'icon'         => 'content-widget-chart-pie',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'formatLast30Days',
            'classV14'     => BotTypeDistributionWidget::class,
            'classV13'     => null,
            'dataProvider' => BotDimensionDataProvider::class,
            'options'      => ['days' => 30, 'dimension' => 'format'],
            'icon'         => 'content-widget-chart-pie',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'countryLast7Days',
            'classV14'     => CountryDistributionWidget::class,
            'classV13'     => null,
            'dataProvider' => BotDimensionDataProvider::class,
            'options'      => ['days' => 7],
            'icon'         => 'content-widget-chart-pie',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
        [
            'identifier'   => 'countryLast30Days',
            'classV14'     => CountryDistributionWidget::class,
            'classV13'     => null,
            'dataProvider' => BotDimensionDataProvider::class,
            'options'      => ['days' => 30],
            'icon'         => 'content-widget-chart-pie',
            'height'       => 'medium',
            'width'        => 'medium',
        ],
    ];

    $registerWidget = static function (ServicesConfigurator $services, array $widget, string $widgetClass): void {
        $services->set('dashboard.widget.aibottracker.' . $widget['identifier'])
            ->class($widgetClass)
            ->arg('$dataProvider', new Reference($widget['dataProvider']))
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$siteRootRepository', new Reference(SiteRootRepository::class))
            ->arg('$options', $widget['options'])
            ->call('setMeasurementNoticeProvider', [new Reference(MeasurementNoticeProvider::class)])
            ->tag('dashboard.widget', [
                'identifier'     => 'aibottracker-' . $widget['identifier'],
                'groupNames'     => 'aibottracker',
                'title'          => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.' . $widget['identifier'] . '.title',
                'description'    => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.' . $widget['identifier'] . '.description',
                'iconIdentifier' => $widget['icon'],
                'height'         => $widget['height'],
                'width'          => $widget['width'],
            ]);
    };

    $isV14 = interface_exists(WidgetRendererInterface::class);

    foreach ($widgets as $widget) {
        $widgetClass = $isV14 ? $widget['classV14'] : $widget['classV13'];
        if ($widgetClass !== null) {
            $registerWidget($services, $widget, $widgetClass);
        }
    }

    // SinglePageAiBotWidget is v14-only and uses ConnectionPool directly
    // instead of the (provider, siteRootRepository) pair the others share,
    // so it stays registered explicitly outside the table.
    if ($isV14) {
        $services->set('dashboard.widget.aibottracker.singlePageTracker')
            ->class(SinglePageAiBotWidget::class)
            ->arg('$backendViewFactory', new Reference(BackendViewFactory::class))
            ->arg('$connectionPool', new Reference(ConnectionPool::class))
            ->arg('$options', [
                'days' => 7,
            ])
            ->call('setMeasurementNoticeProvider', [new Reference(MeasurementNoticeProvider::class)])
            ->tag('dashboard.widget', [
                'identifier'     => 'aibottracker-singlePageTracker',
                'groupNames'     => 'aibottracker',
                'title'          => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.title',
                'description'    => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.description',
                'iconIdentifier' => 'content-widget-chart-bar',
                'height'         => 'large',
                'width'          => 'medium',
            ]);
    }
};
