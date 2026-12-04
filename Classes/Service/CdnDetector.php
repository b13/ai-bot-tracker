<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Service;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Detects whether a request reached TYPO3 through a CDN or caching proxy.
 *
 * Pages served from such a cache never reach TYPO3 and are not counted.
 * The detection only tells that a cache sits in front of the site; it
 * cannot tell how many requests the cache answered.
 */
class CdnDetector
{
    /**
     * Request headers a CDN adds when it forwards a request to the origin.
     */
    private const HEADERS = [
        'cf-ray' => 'cloudflare',
        'x-amz-cf-id' => 'cloudfront',
        'fastly-ff' => 'fastly',
        'fastly-client-ip' => 'fastly',
        'akamai-origin-hop' => 'akamai',
        'x-varnish' => 'varnish',
    ];

    /**
     * Products named in the Via header.
     */
    private const VIA = [
        'cloudfront' => 'cloudfront',
        'varnish' => 'varnish',
    ];

    /**
     * Product names for display.
     */
    private const LABELS = [
        'cloudflare' => 'Cloudflare',
        'cloudfront' => 'CloudFront',
        'fastly' => 'Fastly',
        'akamai' => 'Akamai',
        'varnish' => 'Varnish',
    ];

    /**
     * The product name of a short CDN name, for display.
     */
    public static function label(string $cdn): string
    {
        return self::LABELS[$cdn] ?? $cdn;
    }

    /**
     * @return string Short CDN name, or an empty string when none was detected.
     */
    public function detect(ServerRequestInterface $request): string
    {
        foreach (self::HEADERS as $header => $name) {
            if ($request->hasHeader($header)) {
                return $name;
            }
        }

        $via = strtolower($request->getHeaderLine('Via'));
        if ($via !== '') {
            foreach (self::VIA as $needle => $name) {
                if (str_contains($via, $needle)) {
                    return $name;
                }
            }
        }

        return '';
    }
}
