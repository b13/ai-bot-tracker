# Configuration

## Site Settings

All settings are site settings. Set them in the site settings editor of the backend or in
`config/sites/<id>/settings.yaml`. The site needs the site set `b13/ai-bot-tracker`
as a dependency; see [Installation](Installation.md#add-the-site-set).

| Setting | Default | Purpose |
|---|---|---|
| `ai_bot_tracker.html.enabled` | `true` | Count HTML pages delivered to bots. Markdown deliveries are counted either way |
| `ai_bot_tracker.html.botTypes` | `'ai_crawler,unknown'` | Comma-separated [bot types](HowItWorks.md#bot-types) counted on HTML pages: `ai_crawler`, `unknown`, `search_engine`, `feed_reader`, `bot` |
| `ai_bot_tracker.cdn.bypassConfigured` | `false` | Bot requests bypass the CDN cache. Removes the lower-bound note from the widgets |
| `ai_bot_tracker.pageModuleStatistics.visibleForAdminsOnly` | `false` | Only admins see the statistics in the Page module |
| `ai_bot_tracker.pageModuleStatistics.visibleForGroups` | `''` | Comma-separated backend user group IDs allowed to see the statistics. Empty: no restriction |

```yaml
# config/sites/<id>/settings.yaml
ai_bot_tracker:
  html:
    enabled: true
    botTypes: 'ai_crawler,unknown'
  cdn:
    bypassConfigured: false
```

**The two settings that change what you see.** `botTypes` decides what the
widgets show as bot traffic: narrow it to `ai_crawler` if HTTP tools of your
own crowd out the AI agents, widen it to `search_engine` if you want to
compare with search crawlers. `bypassConfigured` is a statement, not a switch:
it does not change what is counted, it tells the widgets that your CDN lets bot
requests through. Set it only after the bypass rule is live, or the widgets
claim complete numbers they do not have. See
[Counting Behind a CDN](WhatTheNumbersMean.md#counting-behind-a-cdn).

## The Aggregation Command

```bash
vendor/bin/typo3 ai-bot-tracker:aggregate
```

Run it once a day. It rolls older data up step by step:

| Step | Default Age | Option |
|---|---|---|
| Raw rows → hourly | older than 8 days | `--raw-retention=DAYS` |
| Hourly → daily | older than 32 days | `--hourly-retention=DAYS` |
| Daily → monthly | older than 400 days | `--daily-retention=DAYS` |

`--dry-run` shows what would change without writing anything.

Each step writes two kinds of tables: hits per page, and hits per value of the
dimensions `bot_name`, `bot_type`, `country`, `language`, `format`, and `cdn`.
The widgets read the raw rows and the aggregated tables together, so the
numbers stay the same after a run.

**MySQL or MariaDB only.** The command uses `INSERT … ON DUPLICATE KEY UPDATE`.
On other databases, counting and the widgets work, but the raw table is never
rolled up.

**Without the command**, the raw table keeps one row per counted fetch forever.
The widgets stay correct, but they read more rows with every month.

## Database Tables

| Table | Content |
|---|---|
| `tx_ai_bot_tracker_count` | Raw rows, one per counted fetch; see [What Is Stored](HowItWorks.md#what-is-stored) |
| `tx_ai_bot_tracker_hourly`, `_daily`, `_monthly` | Hits per page and hour, day, or month |
| `tx_ai_bot_tracker_hourly_stats`, `_daily_stats`, `_monthly_stats` | Hits per dimension value, site root, and hour, day, or month |
