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

use B13\AiBotTracker\Storage\AiBotDatabaseStorage;
use B13\AiBotTracker\Widgets\Provider\MeasurementNoticeProvider;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Localization\DateFormatter;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Settings\SettingDefinition;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Dashboard\WidgetApi;
use TYPO3\CMS\Dashboard\Widgets\AdditionalCssInterface;
use TYPO3\CMS\Dashboard\Widgets\EventDataInterface;
use TYPO3\CMS\Dashboard\Widgets\JavaScriptInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetContext;
use TYPO3\CMS\Dashboard\Widgets\WidgetRendererInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetResult;

class SinglePageAiBotWidget implements WidgetRendererInterface, EventDataInterface, AdditionalCssInterface, JavaScriptInterface
{
    private const MAX_PAGES = 3;

    private ?WidgetContext $context = null;
    private ?Locale $locale = null;
    private ?MeasurementNoticeProvider $measurementNoticeProvider = null;

    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly ConnectionPool $connectionPool,
        private readonly array $options = [],
    ) {}

    public function setMeasurementNoticeProvider(MeasurementNoticeProvider $measurementNoticeProvider): void
    {
        $this->measurementNoticeProvider = $measurementNoticeProvider;
    }

    public function getSettingsDefinitions(): array
    {
        return [
            new SettingDefinition(
                key: 'pageIds',
                type: 'string',
                default: $this->options['pageIds'] ?? '',
                label: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.setting.pageIds.label',
                description: 'LLL:EXT:ai_bot_tracker/Resources/Private/Language/locallang.xlf:widget.singlePage.setting.pageIds.description',
            ),
        ];
    }

    public function renderWidget(WidgetContext $context): WidgetResult
    {
        $this->context = $context;
        $days = (int)($this->options['days'] ?? 7);

        $pageIds = $this->getSelectedPageIds($context);
        $pagesInfo = $this->getPagesInfo($pageIds);

        $view = $this->backendViewFactory->create($context->request, ['typo3/cms-dashboard', 'b13/ai-bot-tracker']);
        $view->assignMultiple([
            'pagesInfo' => $pagesInfo,
            'days' => $days,
            'options' => $this->options,
            'configuration' => $this->configuration,
            // The pages can belong to any site, so the notes cover all sites.
            'siteInfo' => null,
            'hasMultipleSites' => false,
            'measurement' => $pagesInfo !== [] ? $this->measurementNoticeProvider?->getNotices($days, null) : null,
        ]);

        return new WidgetResult(
            content: $view->render('Widget/SinglePageAiBotWidget'),
            refreshable: true,
        );
    }

    public function getEventData(): array
    {
        $days = (int)($this->options['days'] ?? 7);
        $pageIds = $this->getSelectedPageIds($this->context);

        if (empty($pageIds)) {
            return [
                'graphConfig' => [
                    'type' => 'bar',
                    'options' => ['maintainAspectRatio' => false],
                    'data' => ['labels' => [], 'datasets' => []],
                ],
            ];
        }

        return [
            'graphConfig' => [
                'type' => 'bar',
                'options' => [
                    'maintainAspectRatio' => false,
                    'plugins' => [
                        'legend' => [
                            'display' => count($pageIds) > 1,
                            'position' => 'bottom',
                        ],
                        'tooltip' => [
                            'boxPadding' => 5,
                        ],
                    ],
                    'scales' => [
                        'y' => [
                            'ticks' => ['beginAtZero' => true],
                        ],
                        'x' => [
                            'ticks' => ['maxTicksLimit' => 15],
                        ],
                    ],
                ],
                'data' => $this->getChartData($pageIds, $days),
            ],
        ];
    }

    protected function getChartData(array $pageIds, int $days): array
    {
        $labels = [];
        $dateFormatter = new DateFormatter();
        $colors = WidgetApi::getDefaultChartColors();

        $date = new \DateTimeImmutable('today 00:00');
        $period = new \DatePeriod(
            $date->modify('-' . $days . ' days'),
            new \DateInterval('P1D'),
            $date,
            \DatePeriod::EXCLUDE_START_DATE | \DatePeriod::INCLUDE_END_DATE
        );

        foreach ($period as $periodDate) {
            if ($days <= 7) {
                $labels[] = $dateFormatter->format($periodDate, 'E', $this->getLocale());
            } elseif ($days <= 31) {
                $labels[] = $dateFormatter->format($periodDate, 'd', $this->getLocale());
            } else {
                $labels[] = $dateFormatter->format($periodDate, 'd M', $this->getLocale());
            }
        }

        $datasets = [];
        $colorIndex = 0;

        foreach ($pageIds as $pageId) {
            $pageRecord = BackendUtility::getRecord('pages', $pageId, 'uid, title, sys_language_uid, l10n_parent');
            if ($pageRecord === null) {
                continue;
            }

            $canonicalPageId = $pageId;
            if ((int)$pageRecord['sys_language_uid'] > 0 && (int)$pageRecord['l10n_parent'] > 0) {
                $canonicalPageId = (int)$pageRecord['l10n_parent'];
                $pageRecord = BackendUtility::getRecord('pages', $canonicalPageId, 'uid, title');
            }
            $allPageIds = $this->getAllLanguageVersions($canonicalPageId);

            $data = [];
            foreach ($period as $periodDate) {
                $start = $periodDate;
                $end = $periodDate->modify('+1 day');
                $data[] = $this->getHitsForPeriod($allPageIds, $start, $end);
            }

            $datasets[] = [
                'label' => $pageRecord['title'],
                'backgroundColor' => $colors[$colorIndex % count($colors)],
                'data' => $data,
            ];
            $colorIndex++;
        }

        return [
            'labels' => $labels,
            'datasets' => $datasets,
        ];
    }

    protected function getHitsForPeriod(array $pageIds, \DateTimeInterface $start, \DateTimeInterface $end): int
    {
        $startTs = $start->getTimestamp();
        $endTs = $end->getTimestamp();

        $tables = [
            ['table' => AiBotDatabaseStorage::TABLE_NAME, 'field' => 'timestamp', 'sum' => false],
            ['table' => AiBotDatabaseStorage::TABLE_HOURLY, 'field' => 'hour', 'sum' => true],
            ['table' => AiBotDatabaseStorage::TABLE_DAILY, 'field' => 'day', 'sum' => true],
            ['table' => AiBotDatabaseStorage::TABLE_MONTHLY, 'field' => 'month', 'sum' => true],
        ];

        $totalHits = 0;

        foreach ($tables as $tableConfig) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($tableConfig['table']);

            if ($tableConfig['sum']) {
                $queryBuilder->addSelectLiteral('COALESCE(SUM(hits), 0) AS views');
            } else {
                $queryBuilder->count('*');
            }

            $result = $queryBuilder
                ->from($tableConfig['table'])
                ->where(
                    $queryBuilder->expr()->gte($tableConfig['field'], $queryBuilder->createNamedParameter($startTs, ParameterType::INTEGER)),
                    $queryBuilder->expr()->lt($tableConfig['field'], $queryBuilder->createNamedParameter($endTs, ParameterType::INTEGER)),
                    $queryBuilder->expr()->in('page', $queryBuilder->createNamedParameter($pageIds, ArrayParameterType::INTEGER))
                )
                ->executeQuery()
                ->fetchOne();

            $totalHits += (int)$result;
        }

        return $totalHits;
    }

    protected function getAllLanguageVersions(int $canonicalPageId): array
    {
        $pageIds = [$canonicalPageId];

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));

        $translations = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('l10n_parent', $canonicalPageId)
            )
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($translations as $translation) {
            $pageIds[] = (int)$translation['uid'];
        }

        return $pageIds;
    }

    protected function getSelectedPageIds(?WidgetContext $context): array
    {
        $pageIdsString = '';
        if ($context !== null && $context->settings->has('pageIds')) {
            $pageIdsString = (string)$context->settings->get('pageIds');
        }
        if (empty($pageIdsString)) {
            $pageIdsString = $this->options['pageIds'] ?? '';
        }

        if (empty($pageIdsString)) {
            return [];
        }

        $pageIds = [];
        $parts = GeneralUtility::trimExplode(',', $pageIdsString, true);
        foreach ($parts as $part) {
            $pageId = (int)$part;
            if ($pageId > 0) {
                $pageIds[] = $pageId;
            }
            if (count($pageIds) >= self::MAX_PAGES) {
                break;
            }
        }

        return $pageIds;
    }

    protected function getPagesInfo(array $pageIds): array
    {
        $pagesInfo = [];
        foreach ($pageIds as $pageId) {
            $pageRecord = BackendUtility::getRecord('pages', $pageId, 'uid, title, sys_language_uid, l10n_parent');
            if ($pageRecord === null) {
                continue;
            }

            $canonicalPageId = $pageId;
            if ((int)$pageRecord['sys_language_uid'] > 0 && (int)$pageRecord['l10n_parent'] > 0) {
                $canonicalPageId = (int)$pageRecord['l10n_parent'];
                $pageRecord = BackendUtility::getRecord('pages', $canonicalPageId, 'uid, title');
            }

            if ($pageRecord) {
                $pagesInfo[] = [
                    'uid' => $canonicalPageId,
                    'title' => $pageRecord['title'],
                ];
            }
        }
        return $pagesInfo;
    }

    public function getCssFiles(): array
    {
        return [];
    }

    public function getJavaScriptModuleInstructions(): array
    {
        return [
            JavaScriptModuleInstruction::create('@typo3/dashboard/contrib/chartjs.js'),
            JavaScriptModuleInstruction::create('@typo3/dashboard/chart-initializer.js'),
        ];
    }

    /**
     * The locale of the logged-in backend user, resolved on first use.
     */
    private function getLocale(): Locale
    {
        if ($this->locale === null) {
            $language = $GLOBALS['BE_USER']->user['lang'] ?? '';
            $this->locale = is_string($language) && $language !== ''
                ? GeneralUtility::makeInstance(Locales::class)->createLocale($language)
                : new Locale();
        }
        return $this->locale;
    }
}
