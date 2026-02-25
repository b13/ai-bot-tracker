<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Widgets;

use B13\AiBotTracker\Widgets\Provider\TopPagesDataProvider;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

class TopPagesWidget implements WidgetRendererInterface
{
    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly TopPagesDataProvider $dataProvider,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly ConnectionPool $connectionPool,
        private readonly array $options = [],
    ) {}

    public function getSettingsDefinitions(): array
    {
        $siteRoots = $this->getSiteRoots();
        if (count($siteRoots) <= 1) {
            return [];
        }

        $enum = [0 => 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.allSites'];
        foreach ($siteRoots as $siteRoot) {
            $enum[$siteRoot['uid']] = $siteRoot['title'] . ' [' . $siteRoot['uid'] . ']';
        }

        return [
            new SettingDefinition(
                key: 'siteRoot',
                type: 'int',
                default: (int)($this->options['rootPageId'] ?? 0),
                label: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.label',
                description: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.setting.siteRoot.description',
                enum: $enum,
            ),
        ];
    }

    public function renderWidget(WidgetContext $context): WidgetResult
    {
        $days = (int)($this->options['days'] ?? 30);
        $limit = (int)($this->options['limit'] ?? 10);

        $rootPageId = null;
        if ($context->settings->has('siteRoot')) {
            $rootPageId = (int)$context->settings->get('siteRoot');
        }
        if ($rootPageId === 0 || $rootPageId === null) {
            $rootPageId = isset($this->options['rootPageId']) ? (int)$this->options['rootPageId'] : null;
        }

        $siteRoots = $this->getSiteRoots();
        $siteInfo = null;
        $hasMultipleSites = count($siteRoots) > 1;

        if ($rootPageId !== null) {
            foreach ($siteRoots as $siteRoot) {
                if ((int)$siteRoot['uid'] === $rootPageId) {
                    $siteInfo = ['name' => $siteRoot['title'], 'uid' => $siteRoot['uid']];
                    break;
                }
            }
        }

        $view = $this->backendViewFactory->create($context->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'pages' => $this->dataProvider->getTopPages($days, $limit, $rootPageId),
            'options' => $this->options,
            'configuration' => $this->configuration,
            'days' => $days,
            'siteInfo' => $siteInfo,
            'hasMultipleSites' => $hasMultipleSites,
        ]);

        return new WidgetResult(
            content: $view->render('Widget/TopPagesWidget'),
            refreshable: true,
        );
    }

    protected function getSiteRoots(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));

        return $queryBuilder
            ->select('uid', 'title')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('is_siteroot', 1),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
