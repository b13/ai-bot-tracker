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

use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

/**
 * Base for TYPO3 v14 dashboard widgets. Adds the per-widget settings UI
 * (siteRoot picker) and the renderWidget signature on top of the shared
 * {@see AbstractAiBotWidget} dependencies. References v14-only types,
 * so it must only be autoloaded when running on v14 — DI in
 * Configuration/Services.php is gated by interface_exists(WidgetRendererInterface::class)
 * to enforce that.
 */
abstract class AbstractV14AiBotWidget extends AbstractAiBotWidget implements WidgetRendererInterface
{
    public function getSettingsDefinitions(): array
    {
        $enum = $this->buildSiteRootEnum();
        if ($enum === null) {
            return [];
        }

        return [
            new SettingDefinition(
                key: 'siteRoot',
                type: 'int',
                default: (int)($this->options['rootPageId'] ?? 0),
                label: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.label',
                description: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.description',
                enum: $enum,
            ),
        ];
    }

    abstract public function renderWidget(WidgetContext $context): WidgetResult;

    /**
     * Pulls the siteRoot from the per-widget UI setting, falling back to
     * the rootPageId baked into $options at service registration time.
     * Accepts null for the context so chart widgets can call this from
     * getEventData() before renderWidget() has cached the context.
     */
    protected function resolveRootPageId(?WidgetContext $context): ?int
    {
        if ($context !== null && $context->settings->has('siteRoot')) {
            $rootPageId = (int)$context->settings->get('siteRoot');
            if ($rootPageId > 0) {
                return $rootPageId;
            }
        }
        return $this->rootPageIdFromOptions();
    }
}
