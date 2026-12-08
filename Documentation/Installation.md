# Installation

## Requirements

- PHP 8.2+
- TYPO3 v13.4 or v14
- [View Tracker](https://b13.com/typo3-extensions/view-tracker) (`b13/view-tracker` ^1.0), installed automatically
- `matomo/device-detector` ^6.0 or ^7.0, installed automatically
- MySQL or MariaDB for the aggregation command (see
  [The Aggregation Command](Configuration.md#the-aggregation-command))

Optional:

| Package | What It Adds |
|---|---|
| `b13/ai-bots-love-markdown` ^0.6 | Serves pages as Markdown to AI agents. Markdown deliveries are then counted with their own format |
| `b13/view-tracker-cdn-country` | Country detection from CDN headers (Cloudflare, Fastly, CloudFront) |
| `b13/view-tracker-geoip` | Country detection from a GeoIP database |

Without a country package, the country column stays empty and the country
widget has nothing to show.

## Install the Extension

```bash
composer require b13/ai-bot-tracker
vendor/bin/typo3 extension:setup
```

`extension:setup` creates the database tables. Counting starts right away: HTML
pages fetched by AI agents and unidentified automated clients are counted on
every site, with the defaults described in
[Configuration](Configuration.md#site-settings).

## Add the Site Set

To change the settings of a site in the backend or in `settings.yaml`, add the
site set to the site configuration:

```yaml
# config/sites/<id>/config.yaml
dependencies:
  - b13/ai-bot-tracker
```

## Schedule the Aggregation

Every counted fetch writes one row into the raw table. Run the aggregation
command once a day, from the TYPO3 scheduler ("Execute console commands") or
from cron:

```bash
vendor/bin/typo3 ai-bot-tracker:aggregate
```

It rolls rows older than eight days up into hourly, daily, and monthly tables.
Without it, the raw table grows with every bot fetch. Details in
[The Aggregation Command](Configuration.md#the-aggregation-command).

## Updating From 1.0

Run the database schema update (`vendor/bin/typo3 extension:setup` or
"Analyze Database Structure" in the Install Tool). The raw table gets the
columns `format` and `cdn`. Existing rows are marked as Markdown, because 1.0
counted Markdown deliveries only.

## Production Checklist

- [ ] The schema update has run, and the raw table has the columns `format`
      and `cdn`.
- [ ] The aggregation command runs daily, on MySQL or MariaDB.
- [ ] If the site is behind a CDN or caching proxy: bot requests bypass the
      cache, and `ai_bot_tracker.cdn.bypassConfigured` is set. Otherwise every
      number is a lower bound. See
      [Counting Behind a CDN](WhatTheNumbersMean.md#counting-behind-a-cdn).
- [ ] `ai_bot_tracker.html.botTypes` fits the site. The default counts AI
      agents and unidentified automated clients; see
      [Bot Types](HowItWorks.md#bot-types).
- [ ] If not every editor should see bot numbers in the Page module, the
      visibility settings are set. See
      [Who Sees the Page Module Statistics](DashboardAndPageModule.md#who-sees-the-page-module-statistics).

## Smoke Test

Fetch a page with an AI agent's user agent, with plain curl, and with a
browser user agent:

```bash
# Counted as ai_crawler, format html
curl -A "Mozilla/5.0 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)" https://example.com/some-page/

# Counted as unknown: plain curl looks automated but is not a known bot
curl https://example.com/some-page/

# Not counted on HTML pages: browser user agent
curl -A "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36" https://example.com/some-page/
```

Then look at the newest rows:

```sql
SELECT bot_name, bot_type, format, cdn FROM tx_ai_bot_tracker_count ORDER BY timestamp DESC LIMIT 10;
```

You should see one row for `ChatGPT-User` and one for `curl`. If the `cdn`
column is filled, the request came through a CDN, and repeated fetches may be
answered from its cache.
