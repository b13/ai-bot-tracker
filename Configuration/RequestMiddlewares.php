<?php

return [
    'frontend' => [
        'b13/ai-bot-tracker/html' => [
            'target' => \B13\AiBotTracker\Middleware\AiBotTrackingMiddleware::class,
            // Needs the resolved page. Sits outside the page rendering so it
            // also sees pages served from the page cache, and outside the
            // Markdown conversion of b13/ai-bots-love-markdown, whose
            // responses it recognizes by their content type and leaves alone.
            'after' => [
                'typo3/cms-frontend/page-resolver',
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
    ],
];
