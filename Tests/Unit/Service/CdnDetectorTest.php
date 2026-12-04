<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Tests\Unit\Service;

use B13\AiBotTracker\Service\CdnDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CdnDetectorTest extends UnitTestCase
{
    public static function headerProvider(): \Generator
    {
        yield 'Cloudflare' => [['CF-Ray' => '8f1c2d3e4f5a6b7c-FRA'], 'cloudflare'];
        yield 'CloudFront' => [['X-Amz-Cf-Id' => 'abc=='], 'cloudfront'];
        yield 'CloudFront via' => [['Via' => '1.1 0123456789abcdef.cloudfront.net (CloudFront)'], 'cloudfront'];
        yield 'Fastly' => [['Fastly-FF' => 'cache-fra1'], 'fastly'];
        yield 'Akamai' => [['Akamai-Origin-Hop' => '2'], 'akamai'];
        yield 'Varnish' => [['X-Varnish' => '32770'], 'varnish'];
        yield 'Varnish via' => [['Via' => '1.1 varnish (Varnish/7.4)'], 'varnish'];
        yield 'no proxy' => [[], ''];
        yield 'unknown proxy' => [['Via' => '1.1 squid'], ''];
    }

    #[Test]
    #[DataProvider('headerProvider')]
    public function detectsCdnFromRequestHeaders(array $headers, string $expected): void
    {
        $request = new ServerRequest('https://example.com/', 'GET', 'php://input', $headers);

        self::assertSame($expected, (new CdnDetector())->detect($request));
    }

    #[Test]
    public function labelReturnsTheProductName(): void
    {
        self::assertSame('Cloudflare', CdnDetector::label('cloudflare'));
        self::assertSame('CloudFront', CdnDetector::label('cloudfront'));
        self::assertSame('other-cdn', CdnDetector::label('other-cdn'));
    }
}
