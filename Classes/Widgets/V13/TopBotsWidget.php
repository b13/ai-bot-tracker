<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "ai_bot_tracker" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\AiBotTracker\Widgets\V13;

use B13\AiBotTracker\Widgets\Provider\TopBotsDataProvider;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\Widgets\RequestAwareWidgetInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;

/**
 * v13 port of {@see \B13\AiBotTracker\Widgets\TopBotsWidget}. Uses the older
 * TYPO3 v13 widget API (WidgetInterface + RequestAwareWidgetInterface) which
 * has no per-widget settings UI — siteRoot is taken from $options['rootPageId']
 * only.
 */
class TopBotsWidget implements WidgetInterface, RequestAwareWidgetInterface
{
    private ServerRequestInterface $request;

    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly TopBotsDataProvider $dataProvider,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly ConnectionPool $connectionPool,
        private readonly array $options = [],
    ) {}

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function renderWidgetContent(): string
    {
        $days = (int)($this->options['days'] ?? 30);
        $limit = (int)($this->options['limit'] ?? 10);
        $rootPageId = isset($this->options['rootPageId']) ? (int)$this->options['rootPageId'] : null;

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

        $view = $this->backendViewFactory->create($this->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'bots' => $this->dataProvider->getTopBots($days, $limit, $rootPageId),
            'options' => $this->options,
            'configuration' => $this->configuration,
            'days' => $days,
            'siteInfo' => $siteInfo,
            'hasMultipleSites' => $hasMultipleSites,
        ]);

        return $view->render('Widget/TopBotsWidget');
    }

    public function getOptions(): array
    {
        return $this->options;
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
