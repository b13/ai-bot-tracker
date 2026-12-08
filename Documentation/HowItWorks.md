# How It Works

## Counting on the Server

AI agents fetch a page, read it, and leave. They do not run JavaScript and do
not load images, so analytics scripts and tracking pixels never see them.
AI Bot Tracker therefore counts on the server, at the moment TYPO3 delivers the
page.

There are two counting points, one per format. Each fetch is counted once.

### HTML Pages

A frontend middleware looks at every response after the page has been
resolved. It counts a fetch when all of this is true:

- The request is a `GET` and the response has status 200.
- The response is HTML (`Content-Type: text/html`).
- The request belongs to a site and resolves to a page.
- HTML counting is on for the site (`ai_bot_tracker.html.enabled`).
- The user agent belongs to one of the bot types in
  `ai_bot_tracker.html.botTypes`. Browsers (`human`) are never counted on HTML
  pages.

The middleware sits outside the page rendering, so pages served from the TYPO3
page cache are counted too. A cache in front of TYPO3 is a different matter;
see [Counting Behind a CDN](WhatTheNumbersMean.md#counting-behind-a-cdn).

### Markdown Pages

With `b13/ai-bots-love-markdown` installed, every Markdown delivery is counted,
whatever the user agent. A Markdown request with a browser user agent is
counted as `human`: hardly any person reads raw Markdown, so these are almost
always tools that do not identify themselves.

The HTML middleware recognizes Markdown responses by their content type and
leaves them alone, so a Markdown delivery is not counted twice.

Without `b13/ai-bots-love-markdown`, only HTML pages are counted.

## Bot Identification

The user agent decides. It is set by the client and proves nothing: a client
that presents itself as a regular browser is treated as a browser, whatever it
really is.

The check runs in three steps:

1. **Known AI agents first.** The user agent is compared against a list of AI
   agent tokens: ChatGPT and OpenAI, Claude, Perplexity, Gemini and Vertex AI,
   Mistral, DuckDuckGo, Meta, Amazon, Apple, ByteDance, Common Crawl, Cohere,
   Diffbot, You.com, AI2, and Phind. A match is an `ai_crawler`, named after
   the token, for example `ChatGPT-User`.
2. **Browsers are skipped.** A user agent without any sign of automation (words
   like `bot`, `crawl`, `fetch`, `python`, `curl`, `headless`, or a URL) is
   treated as a browser. This keeps the cost per request low.
3. **Everything else goes through `matomo/device-detector`.** A known bot gets
   its name and a bot type from the detector's category. A client that looks
   automated but is no known bot is `unknown`, named after the client the
   detector recognizes, for example `curl` or `Python Requests`.

## Bot Types

| Bot Type | Meaning | Counted on HTML Pages by Default |
|---|---|---|
| `ai_crawler` | AI agent, AI search crawler, or AI training crawler | yes |
| `unknown` | Looks automated, but matches no known bot: HTTP libraries, headless browsers, new agents | yes |
| `search_engine` | Search engine crawler | no |
| `feed_reader` | Feed reader | no |
| `bot` | Other known bot, such as SEO tools, uptime monitors, and link previews | no |
| `human` | Browser user agent | never; only on Markdown pages |

**Why `unknown` is on by default.** Many AI agents do not announce themselves.
Agents built on HTTP libraries or headless browsers show up as `curl`,
`Python Requests`, `Headless Chrome`, and the like. Leaving them out would hide
part of the traffic you want to see. The price is that scripts and tools of
your own land there too. Well-known uptime monitors and link previews, such as
UptimeRobot, Pingdom, or Slackbot, are recognized as `bot` and do not end up
in `unknown`.

The widget footers show the share of `unknown` and `human` fetches, and the
Bot Type Distribution widget shows each type. If unidentified clients dominate
your numbers, narrow the setting to `botTypes: 'ai_crawler'`.

**Why search engines are off.** Googlebot and other search crawlers fetch HTML
pages often and would bury the AI numbers. Add `search_engine` to `botTypes`
if you want to compare them.

## What Is Stored

One row per counted fetch, in `tx_ai_bot_tracker_count`:

| Column | Content |
|---|---|
| `page` | Page ID |
| `bot_name` | Name of the bot or client, for example `ChatGPT-User` |
| `bot_type` | One of the bot types above |
| `timestamp` | Time of the fetch |
| `language` | Two-letter language from the client's `Accept-Language` header, if any |
| `country` | Country code, if a country package of View Tracker is installed |
| `format` | `html` or `markdown` |
| `cdn` | CDN or caching proxy the request came through, if detected |

No IP address and no full user agent are stored.

**Country.** AI Bot Tracker dispatches the `EnrichTrackingDataEvent` of
`b13/view-tracker`, so the country listeners of `b13/view-tracker-cdn-country`
or `b13/view-tracker-geoip` fill in the country. View Tracker itself skips
bots; AI Bot Tracker counts them on purpose. The visits of people are
counted by [View Tracker](https://b13.com/typo3-extensions/view-tracker), and
[View Tracker Pro](https://b13.com/products/view-tracker-pro-for-typo3) turns
them into dashboards, an analysis, exports, and mail reports.

Raw rows are rolled up into hourly, daily, and monthly tables by the
[aggregation command](Configuration.md#the-aggregation-command).
