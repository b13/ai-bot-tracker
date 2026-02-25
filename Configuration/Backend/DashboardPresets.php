<?php

declare(strict_types=1);

return [
    'aiBotAnalytics' => [
        'title' => 'AI Bot Analytics',
        'description' => 'Dashboard preset for monitoring AI bot consumption of Markdown pages',
        'iconIdentifier' => 'content-widget-chart-bar',
        'defaultWidgets' => [
            'aibottracker-topBotsLast7Days',
            'aibottracker-timelineLast30Days',
            'aibottracker-botTypeLast30Days',
            'aibottracker-topPagesLast30Days',
            'aibottracker-countryLast30Days',
        ],
        'showInWizard' => true,
    ],
];
