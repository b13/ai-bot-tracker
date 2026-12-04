<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Unit\Widgets\Provider;

use B13\AiBotTracker\Widgets\Provider\AiBotTimelineDataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AiBotTimelineDataProviderTest extends UnitTestCase
{
    #[Test]
    public function canBeBuiltWithoutBackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        $provider = new AiBotTimelineDataProvider($this->createMock(ConnectionPool::class));

        self::assertInstanceOf(AiBotTimelineDataProvider::class, $provider);
    }

    #[Test]
    public function usesDefaultLocaleWithoutBackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        $provider = new AiBotTimelineDataProvider($this->createMock(ConnectionPool::class));
        $locale = (new \ReflectionMethod($provider, 'getLocale'))->invoke($provider);

        self::assertEquals(new Locale(), $locale);
    }
}
