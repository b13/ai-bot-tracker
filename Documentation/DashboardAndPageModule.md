# Dashboard and Page Module

## Dashboard Widgets

The widgets are grouped under **AI Bot Tracker** in the TYPO3 Dashboard.

![The AI Bot Analytics preset dashboard with six widgets](Images/dashboard-ai-bot-analytics.png)

| Widget | Periods | TYPO3 |
|---|---|---|
| **Top AI Bots**—the most active bots, with a trend against the previous period | 7 days, 30 days | v13, v14 |
| **Top Pages for AI**—the most fetched pages | 7 days, 30 days | v13, v14 |
| **AI Hits Timeline**—fetches per day | 7 days, 30 days | v13, v14 |
| **Bot Type Distribution**—share of each [bot type](HowItWorks.md#bot-types) | 7 days, 30 days | v14 |
| **HTML vs. Markdown**—share of each format | 30 days | v14 |
| **AI Request Countries**—countries the fetches came from | 7 days, 30 days | v14 |
| **Single Page AI Tracker**—fetches per day for up to three pages | 7 days | v14 |

**Preset dashboard.** When you create a new dashboard, choose the preset
**AI Bot Analytics**. It contains Top AI Bots (7 days), the timeline, bot
types, formats, top pages, and countries (30 days each).

**Which bots the widgets show.** The widgets show every counted fetch. On HTML
pages, which bot types are counted is decided by the `botTypes` setting; on
Markdown pages, every fetch is counted. The widgets do not filter again, so
`unknown` fetches appear next to the AI agents. Bot Type Distribution shows
how much of the total they make up.

**Country widget.** It needs `b13/view-tracker-cdn-country` or
`b13/view-tracker-geoip`. Without one of them, the country column stays empty.

**Single Page AI Tracker.** Enter up to three page IDs in the widget settings,
separated by commas. Translations are counted together with their default
language page.

## Filtering by Site

With more than one site root, the widgets on TYPO3 v14 get a **Site** setting:
one site, or "All sites". The footer names the site the numbers belong to.
TYPO3 v13 has no settings per widget, so the v13 widgets always show all sites.

## The Widget Footer

Below the numbers, each widget names the site and adds a line of short notes:
the share of unidentified fetches, the lower bound behind a CDN with a link to
the bypass examples, and the reminder that a fetch does not mean the content
was used. Hover over a note for the full explanation. What the notes mean and
what to do about them is in [What the Numbers Mean](WhatTheNumbersMean.md).

![The Top AI Bots widget with bot name, type, hits, and trend, and the footer line with the notes on the CDN lower bound and unidentified fetches](Images/widget-top-ai-bots.png)

## Page Module Statistics

The Page module shows a two-line statistics block above the content of a page:
the number of fetches since tracking started, a small bar chart of the fetches
per day in the last seven days with their sum, and the five most active bots of
those seven days. Hover over a bar for the date and the number of fetches, or
over a bot for its type. Translations of the page are counted together with it.
Pages without any fetch show no block. The block follows the language of the
backend user.

![The statistics block in the Page module: total fetches, a bar chart of the last seven days with their sum, and the five most active bots of those days](Images/page-module-statistics.png)

The total and the days include fetches the
[aggregation](Configuration.md#the-aggregation-command) has already moved out
of the raw table. The bot list needs the raw rows, so it covers the last seven
days; keep the raw retention at seven days or more.

## Who Sees the Page Module Statistics

By default, every backend user who can open the Page module sees the block.
Two site settings narrow that audience. Admins always see it.

```yaml
# config/sites/<id>/settings.yaml
ai_bot_tracker:
  pageModuleStatistics:
    # Only admins see the block
    visibleForAdminsOnly: true
    # Or keep visibleForAdminsOnly: false and allow these backend user groups.
    # Empty (default): no group restriction.
    visibleForGroups: '12,17'
```

| `visibleForAdminsOnly` | `visibleForGroups` | Does a Non-Admin See the Block? |
|---|---|---|
| `false` (default) | empty (default) | yes |
| `false` | `'12,17'` | only as a member of group 12 or 17 |
| `true` | ignored | never |

When the Page module cannot tell which site a page belongs to, the block is
hidden for non-admins.
