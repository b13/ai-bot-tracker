<?php

/** @var string $_EXTKEY */
$EM_CONF[$_EXTKEY] = [
    'title' => 'AI Bot Tracker',
    'description' => 'Track AI bot consumption of Markdown pages — timelines, bot identification, countries',
    'category' => 'misc',
    'author' => 'b13 GmbH',
    'author_email' => 'typo3@b13.com',
    'author_company' => 'b13 GmbH',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.99.99',
            'view_tracker' => '1.0.0-1.99.99',
            'backend' => '13.4.0-14.99.99',
            'dashboard' => '13.4.0-14.99.99',
            'frontend' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'ai_bots_love_markdown' => '0.6.0-0.99.99',
        ],
    ],
];
