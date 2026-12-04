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

use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\EventDataInterface;
use TYPO3\CMS\Dashboard\Widgets\JavaScriptInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

/**
 * Base for v14 chart widgets (Timeline, BotType, Country). Adds the
 * EventData / CSS / JS interfaces and a render shell that defers data
 * fetching to getEventData(). The context is cached during
 * renderWidget() so getEventData() can re-derive the siteRoot.
 */
abstract class AbstractV14ChartWidget extends AbstractV14AiBotWidget implements EventDataInterface, AdditionalCssInterface, JavaScriptInterface
{
    protected ?WidgetContext $context = null;

    /**
     * Standard render path for chart widgets — no data fetch here; the
     * Dashboard JS pulls the chart payload from getEventData() afterwards.
     */
    protected function renderChartShell(WidgetContext $context, string $template): WidgetResult
    {
        $this->context = $context;
        $rootPageId = $this->resolveRootPageId($context);
        $siteContext = $this->resolveFooterContext($rootPageId);

        $view = $this->backendViewFactory->create($context->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'options' => $this->options,
            'configuration' => $this->configuration,
            ...$siteContext,
        ]);

        return new WidgetResult(
            content: $view->render($template),
            refreshable: true,
        );
    }

    /**
     * Wraps the data provider's chart payload in a doughnut graphConfig
     * and augments labels with percentage shares. Used by the
     * distribution widgets.
     */
    protected function buildDoughnutEventData(array $chartData): array
    {
        $total = array_sum($chartData['datasets'][0]['data'] ?? []);
        if ($total > 0) {
            $labelsWithPercent = [];
            foreach ($chartData['labels'] as $index => $label) {
                $value = $chartData['datasets'][0]['data'][$index] ?? 0;
                $percent = round(($value / $total) * 100, 1);
                $labelsWithPercent[] = $label . ' (' . $percent . '%)';
            }
            $chartData['labels'] = $labelsWithPercent;
        }

        return [
            'graphConfig' => [
                'type' => 'doughnut',
                'options' => [
                    'maintainAspectRatio' => false,
                    'plugins' => [
                        'legend' => [
                            'display' => true,
                            'position' => 'right',
                        ],
                        'tooltip' => [
                            'boxPadding' => 5,
                        ],
                    ],
                ],
                'data' => $chartData,
            ],
        ];
    }

    public function getCssFiles(): array
    {
        return [];
    }

    public function getJavaScriptModuleInstructions(): array
    {
        return [
            JavaScriptModuleInstruction::create('@typo3/dashboard/contrib/chartjs.js'),
            JavaScriptModuleInstruction::create('@typo3/dashboard/chart-initializer.js'),
        ];
    }
}
