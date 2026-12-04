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

use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\EventDataInterface;
use TYPO3\CMS\Dashboard\Widgets\JavaScriptInterface;

/**
 * Base for v13 chart widget ports. Adds the EventData / CSS / JS
 * interfaces and a render shell that defers chart data fetching to
 * getEventData(). v13 has no per-widget settings UI, so siteRoot is
 * resolved purely from $options['rootPageId'].
 */
abstract class AbstractV13ChartWidget extends AbstractV13AiBotWidget implements EventDataInterface, AdditionalCssInterface, JavaScriptInterface
{
    /**
     * Standard render path for v13 chart widgets — no data fetch here.
     */
    protected function renderChartShell(string $template): string
    {
        $rootPageId = $this->rootPageIdFromOptions();
        $siteContext = $this->resolveFooterContext($rootPageId);

        $view = $this->backendViewFactory->create($this->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'options' => $this->options,
            'configuration' => $this->configuration,
            ...$siteContext,
        ]);

        return $view->render($template);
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
