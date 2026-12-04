<?php

declare(strict_types=1);

return [
    'aiBotAnalytics' => [
        'title' => 'AI Bot Analytics',
        'description' => 'Dashboard preset for monitoring pages fetched by AI bots',
        'iconIdentifier' => 'content-widget-chart-bar',
        'defaultWidgets' => [
            'aibottracker-topBotsLast7Days',
            'aibottracker-timelineLast30Days',
            'aibottracker-botTypeLast30Days',
            'aibottracker-formatLast30Days',
            'aibottracker-topPagesLast30Days',
            'aibottracker-countryLast30Days',
        ],
        'showInWizard' => true,
    ],
];
