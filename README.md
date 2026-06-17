# AI Bot Tracker

TYPO3 extension to track AI bot consumption of Markdown pages served by
[ai_bots_love_markdown](https://github.com/b13/ai-bots-love-markdown).

Provides bot identification, time-series aggregation, and dashboard widgets —
giving editors full visibility into which bots visit, which pages they consume,
and how frequently.

## Requirements

- PHP 8.2+
- TYPO3 v13 or v14
- `b13/ai-bots-love-markdown` ^0.2 || ^0.5 || ^0.6
- `b13/view-tracker` ^1.0
- `matomo/device-detector` ^6.0 || ^7.0

Optional (for country detection):
- `b13/view-tracker-cdn-country`
- `b13/view-tracker-geoip`

## Installation

```bash
composer require b13/ai-bot-tracker
```

Then run:

```bash
vendor/bin/typo3 database:updateschema
```

## How It Works

1. **Event listener** hooks into `AfterMarkdownConversionEvent` (fired on every
   successful Markdown page delivery).
2. **Bot identification** via `matomo/device-detector` classifies the User-Agent
   into categories: `ai_crawler`, `search_engine`, `feed_reader`, `bot`, or
   `human`.
3. **Country enrichment** by dispatching `EnrichTrackingDataEvent` from
   `view-tracker` — existing CDN/GeoIP listeners fill in the country
   automatically.
4. **Raw tracking row** is written to `tx_ai_bot_tracker_count` with page ID,
   bot name, bot type, language, country, and timestamp.

**For accurate per-hit counts**, set `ai_bots_love_markdown.cacheable: false`
in your site's `settings.yaml`. Without it, a CDN may serve cached Markdown
responses without reaching the origin and the tracker only sees the first hit
per cached entry per edge location.

Unlike `view-tracker`, this extension **intentionally tracks bot traffic** —
that is its core purpose.

### Known AI Bot Names

GPTBot, ChatGPT-User, OAI-SearchBot, ClaudeBot, Claude-Web, PerplexityBot,
Google-Extended, Gemini, Applebot-Extended, Bytespider, CCBot, Diffbot,
FacebookBot, Meta-ExternalAgent, cohere-ai, Amazonbot.

## Aggregation

A CLI command rolls up raw data into time-series aggregation tables to keep
the database lean:

```bash
vendor/bin/typo3 ai-bot-tracker:aggregate
```

Three-tier rollup:
- **Raw → Hourly** (default: after 8 days)
- **Hourly → Daily** (default: after 32 days)
- **Daily → Monthly** (default: after 400 days)

Dimension stats (bot_name, bot_type, country, language) are aggregated in
separate EAV tables for efficient widget queries.

Options:
- `--raw-retention=DAYS` — days to keep raw data (default: 8)
- `--hourly-retention=DAYS` — days to keep hourly data (default: 32)
- `--daily-retention=DAYS` — days to keep daily data (default: 400)
- `--dry-run` — preview without making changes

Add to your scheduler/cron (e.g. daily):

```
vendor/bin/typo3 ai-bot-tracker:aggregate
```

## Dashboard Widgets

13 widgets available in the TYPO3 Dashboard, grouped under **AI Bot Tracker**:

| Widget | Variants |
|---|---|
| **Top AI Bots** — most active bots by hit count with trend | 7d, 30d |
| **Top Pages for AI** — most consumed pages as Markdown | 7d, 30d |
| **AI Hits Timeline** — bar chart of deliveries over time | 7d, 30d |
| **Bot Type Distribution** — doughnut: ai_crawler vs search_engine vs human | 7d, 30d |
| **Country Distribution** — request origin countries | 7d, 30d |
| **Single Page AI Tracker** — daily breakdown for up to 3 specific pages | configurable |

A preset dashboard **"AI Bot Analytics"** is available when creating a new
dashboard.

All widgets support multi-site filtering when multiple site roots exist.

## Page-module statistics visibility

When the extension renders aggregated AI-bot hits in the Page-module header,
the widget is visible to every backend user that can open the Page module by
default. Two site settings narrow that audience. Admins always see the widget
regardless of these settings.

Import the site set in your `config/sites/<id>/config.yaml`:

```yaml
dependencies:
  - b13/ai-bot-tracker
```

Then override in `config/sites/<id>/settings.yaml`:

```yaml
ai_bot_tracker:
  pageModuleStatistics:
    # Restrict to admin users only — every non-admin loses the widget.
    visibleForAdminsOnly: true
    # OR keep visibleForAdminsOnly: false and limit by BE user group UIDs.
    # Empty (default) means no group restriction.
    visibleForGroups: '12,17'
```

Behaviour matrix (non-admin users):

| `visibleForAdminsOnly` | `visibleForGroups` | Non-admin sees widget? |
|---|---|---|
| `false` (default) | empty (default) | yes — backwards-compatible |
| `false` | `'12,17'` | only if member of group 12 or 17 |
| `true` | (ignored) | never |

## Database Tables

| Table | Purpose |
|---|---|
| `tx_ai_bot_tracker_count` | Raw tracking rows |
| `tx_ai_bot_tracker_hourly` | Hourly aggregated hits per page |
| `tx_ai_bot_tracker_daily` | Daily aggregated hits per page |
| `tx_ai_bot_tracker_monthly` | Monthly aggregated hits per page |
| `tx_ai_bot_tracker_hourly_stats` | Hourly dimension stats (EAV) |
| `tx_ai_bot_tracker_daily_stats` | Daily dimension stats (EAV) |
| `tx_ai_bot_tracker_monthly_stats` | Monthly dimension stats (EAV) |

## Verification

```bash
# Human request
curl -H "Accept: text/markdown" https://your-site.com/some-page/

# Simulate AI bot
curl -A "GPTBot/1.0" -H "Accept: text/markdown" https://your-site.com/some-page/

# Check raw table
SELECT * FROM tx_ai_bot_tracker_count;

# Test aggregation
vendor/bin/typo3 ai-bot-tracker:aggregate --dry-run
```

## License

GPL-2.0-or-later
