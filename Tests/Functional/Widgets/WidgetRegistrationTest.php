<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Functional\Widgets;

use B13\AiBotTracker\Widgets\AbstractAiBotWidget;
use B13\AiBotTracker\Widgets\Provider\MeasurementNoticeProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WidgetRegistrationTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['b13/view-tracker', 'b13/ai-bot-tracker'];

    #[Test]
    public function widgetsReceiveTheMeasurementNotices(): void
    {
        foreach (['topBotsLast30Days', 'topPagesLast7Days'] as $identifier) {
            $widget = $this->get('dashboard.widget.aibottracker.' . $identifier);
            self::assertInstanceOf(AbstractAiBotWidget::class, $widget);
            $provider = (new \ReflectionProperty(AbstractAiBotWidget::class, 'measurementNoticeProvider'))->getValue($widget);
            self::assertInstanceOf(MeasurementNoticeProvider::class, $provider, $identifier);
        }
    }
}
