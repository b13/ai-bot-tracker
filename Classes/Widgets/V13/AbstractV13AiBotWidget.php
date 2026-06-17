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

use B13\AiBotTracker\Widgets\AbstractAiBotWidget;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Dashboard\Widgets\RequestAwareWidgetInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;

/**
 * Base for the TYPO3 v13 widget ports. Implements the v13 widget
 * surface (WidgetInterface + RequestAwareWidgetInterface) on top of
 * the shared {@see AbstractAiBotWidget} dependencies. v13 has no
 * per-widget settings UI, so siteRoot is taken from
 * $options['rootPageId'] via the inherited rootPageIdFromOptions().
 */
abstract class AbstractV13AiBotWidget extends AbstractAiBotWidget implements WidgetInterface, RequestAwareWidgetInterface
{
    protected ServerRequestInterface $request;

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    abstract public function renderWidgetContent(): string;

    public function getOptions(): array
    {
        return $this->options;
    }
}
