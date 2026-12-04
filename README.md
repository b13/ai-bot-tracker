# AI Bot Tracker

TYPO3 extension that counts how often AI agents and other bots fetch your
pages, as regular HTML or as Markdown, and shows the numbers in dashboard
widgets: which bots come, which pages they read, and how this changes over
time.

Release notes live in [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.2+
- TYPO3 v13.4 or v14
- `b13/view-tracker` ^1.0
- `matomo/device-detector` ^6.0 || ^7.0

Optional:

- `b13/ai-bots-love-markdown` ^0.6 — serves pages as Markdown to AI agents.
  Markdown deliveries are then counted with their own format.
- `b13/view-tracker-cdn-country` or `b13/view-tracker-geoip` — country
  detection.

## Installation

```bash
composer require b13/ai-bot-tracker
vendor/bin/typo3 extension:setup
```

Add the site set to `config/sites/<id>/config.yaml` to adjust the settings
below:

```yaml
dependencies:
  - b13/ai-bot-tracker
```

## How it works

**HTML pages.** A frontend middleware looks at every successful `GET`
request for a TYPO3 page that returns HTML, including pages served from the
TYPO3 page cache. If the user agent belongs to a bot type that should be
counted, one row is written.

**Markdown pages.** With `b13/ai-bots-love-markdown` installed, every
Markdown delivery is counted, regardless of the bot type. Requests for
Markdown with a regular browser user agent are counted as `human`: they are
almost always tools that do not identify themselves.

**Bot identification.** Known AI agents (ChatGPT, OpenAI, Claude, Perplexity,
Gemini and Vertex AI, Mistral, DuckDuckGo, Meta, Amazon, Apple, ByteDance,
Common Crawl, Cohere, Diffbot, You.com, AI2, Phind) are matched by their user
agent token first. All other clients that look automated go through
`matomo/device-detector`. Each row gets one of these bot types:

| Bot type | Meaning |
|---|---|
| `ai_crawler` | AI agent, AI search crawler, or AI training crawler |
| `unknown` | Looks automated, but matches no known bot |
| `search_engine` | Search engine crawler |
| `feed_reader` | Feed reader |
| `bot` | Other known bot, such as SEO tools and uptime monitors |
| `human` | Browser user agent (Markdown deliveries only) |

**Country and language.** The extension dispatches `EnrichTrackingDataEvent`
of `b13/view-tracker`, so installed country listeners (CDN header, GeoIP) fill
in the country. The language comes from the `Accept-Language` header.

Unlike `view-tracker`, this extension **counts bot traffic on purpose**.

## Site settings

```yaml
# config/sites/<id>/settings.yaml
ai_bot_tracker:
  html:
    # Count HTML pages delivered to bots (default: true)
    enabled: true
    # Bot types counted on HTML pages (default: 'ai_crawler,unknown')
    botTypes: 'ai_crawler,unknown'
  cdn:
    # Bot requests bypass the CDN cache (default: false)
    bypassConfigured: false
```

Search engines and other bots fetch HTML pages often and would bury the AI
numbers, so they are off by default. Add `search_engine`, `feed_reader`, or
`bot` to `botTypes` to count them as well.

`unknown` is counted by default because AI agents do not always identify
themselves. It also catches HTTP libraries, uptime checks, and link previews
that no detector knows. The widgets show these fetches together with the AI
agents; the Bot Type Distribution widget and the footer note show their share.
If such clients dominate your numbers, set `botTypes: 'ai_crawler'`.

## What the numbers do not cover

The widget footers point out three limits:

- **Not identified.** The share of fetches by `unknown` and `human` clients.
  If that share rises sharply against the previous period of the same length,
  the footer marks it: a new crawler or a disguised client may be behind it.
- **Lower bound behind a CDN.** Pages answered from a CDN or caching proxy
  never reach TYPO3 and are not counted. When requests arrive through
  Cloudflare, CloudFront, Fastly, Akamai, or Varnish (at least 5 % of the
  fetches in the period), the widgets mark the numbers as a lower bound. With
  "All sites" selected, the note disappears only when every site sets
  `bypassConfigured`.
- **Fetched does not mean used.** A fetch shows that a bot read the page, not
  that its content appears in an answer.

### Counting behind a CDN

To count every fetch, let bot requests bypass the cache, then set
`ai_bot_tracker.cdn.bypassConfigured: true`. The user agent tokens below cover
the most common AI agents. Extend the list as needed; unidentified clients
are still answered from the cache.

**Cloudflare** — create a Cache Rule with the action "Bypass cache":

```
(http.user_agent contains "GPTBot") or (http.user_agent contains "ChatGPT-User")
or (http.user_agent contains "OAI-SearchBot") or (http.user_agent contains "ClaudeBot")
or (http.user_agent contains "Claude-User") or (http.user_agent contains "PerplexityBot")
or (http.user_agent contains "Perplexity-User")
```

**Fastly** (VCL, `vcl_recv`):

```vcl
if (req.http.User-Agent ~ "(GPTBot|ChatGPT-User|OAI-SearchBot|ClaudeBot|Claude-User|PerplexityBot|Perplexity-User)") {
  return(pass);
}
```

**Varnish** (`vcl_recv`):

```vcl
if (req.http.User-Agent ~ "(GPTBot|ChatGPT-User|OAI-SearchBot|ClaudeBot|Claude-User|PerplexityBot|Perplexity-User)") {
  return (pass);
}
```

For Markdown deliveries, also set `ai_bots_love_markdown.cacheable: false`,
so that CDNs do not cache the Markdown responses.

## Dashboard widgets

Grouped under **AI Bot Tracker** in the TYPO3 Dashboard:

| Widget | Variants |
|---|---|
| **Top AI Bots** — most active bots with trend | 7d, 30d |
| **Top Pages for AI** — most fetched pages | 7d, 30d |
| **AI Hits Timeline** — fetches over time | 7d, 30d |
| **Bot Type Distribution** — share per bot type (v14) | 7d, 30d |
| **HTML vs. Markdown** — share per format (v14) | 30d |
| **AI Request Countries** — origin countries (v14) | 7d, 30d |
| **Single Page AI Tracker** — daily breakdown for up to 3 pages (v14) | configurable |

A preset dashboard **"AI Bot Analytics"** is available when creating a new
dashboard. All widgets can be filtered by site when several site roots exist.

## Page-module statistics visibility

When the extension shows AI-bot hits in the Page-module header, every backend
user who can open the Page module sees them by default. Two site settings
narrow that audience. Admins always see the statistics.

```yaml
ai_bot_tracker:
  pageModuleStatistics:
    # Restrict to admin users only
    visibleForAdminsOnly: true
    # OR keep visibleForAdminsOnly: false and limit by backend user group UIDs.
    # Empty (default) means no group restriction.
    visibleForGroups: '12,17'
```

| `visibleForAdminsOnly` | `visibleForGroups` | Non-admin sees statistics? |
|---|---|---|
| `false` (default) | empty (default) | yes |
| `false` | `'12,17'` | only if member of group 12 or 17 |
| `true` | (ignored) | never |

## Aggregation

A CLI command rolls raw data up into time-series tables to keep the database
small. Run it daily, for example from the TYPO3 scheduler or cron:

```bash
vendor/bin/typo3 ai-bot-tracker:aggregate
```

- **Raw → hourly** after 8 days (`--raw-retention=DAYS`)
- **Hourly → daily** after 32 days (`--hourly-retention=DAYS`)
- **Daily → monthly** after 400 days (`--daily-retention=DAYS`)
- `--dry-run` shows what would change

The dimensions `bot_name`, `bot_type`, `country`, `language`, `format`, and
`cdn` are aggregated into separate tables for the widget queries. The command
uses `INSERT … ON DUPLICATE KEY UPDATE` and needs MySQL or MariaDB.

## Database tables

| Table | Purpose |
|---|---|
| `tx_ai_bot_tracker_count` | Raw rows, one per counted fetch |
| `tx_ai_bot_tracker_hourly` / `_daily` / `_monthly` | Hits per page |
| `tx_ai_bot_tracker_hourly_stats` / `_daily_stats` / `_monthly_stats` | Hits per dimension value |

## Verification

```bash
# Counted as ai_crawler, format html
curl -A "Mozilla/5.0 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)" https://your-site.com/some-page/

# Counted as unknown: plain curl looks automated but is not a known bot
curl https://your-site.com/some-page/

# Not counted on HTML pages: browser user agent
curl -A "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36" https://your-site.com/some-page/

```

```sql
SELECT bot_name, bot_type, format, cdn FROM tx_ai_bot_tracker_count ORDER BY timestamp DESC LIMIT 10;
```

## Development

```bash
composer install
composer test:unit
typo3DatabaseDriver=pdo_sqlite composer test:functional
```

The aggregation tests run on MySQL or MariaDB only; set the `typo3Database*`
environment variables accordingly.

## License

GPL-2.0-or-later

## Credits

AI Bot Tracker was created by David Steeb and is maintained by
[b13 GmbH](https://b13.com/?utm_source=ai_bot_tracker&utm_medium=readme), Stuttgart, Germany.

[Find more TYPO3 extensions we have developed](https://b13.com/useful-typo3-extensions-from-b13-to-you?utm_source=ai_bot_tracker&utm_medium=readme)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
