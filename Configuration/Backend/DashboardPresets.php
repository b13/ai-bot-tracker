<?php

declare(strict_types=1);

return [
    'aiBotAnalytics' => [
        'title' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:dashboardPreset.title',
        'description' => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:dashboardPreset.description',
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
