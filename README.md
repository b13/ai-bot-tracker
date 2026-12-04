# AI Bot Tracker for TYPO3—See Which AI Agents Read Your Pages

ChatGPT, Claude, Perplexity, and other AI agents fetch your pages to answer
questions, build search indexes, and train models. Your analytics do not see
them: they run no JavaScript and load no images, so a tracking pixel never
fires.

AI Bot Tracker counts these fetches on the server, at the moment TYPO3
delivers the page, including pages from the TYPO3 page cache. It shows which
bots come, which pages they read, and whether they get HTML or Markdown, in
dashboard widgets and in the Page module.

The widgets also say what the numbers do not cover: fetches by clients that
cannot be identified, fetches answered from a CDN cache, and the difference
between a page that was fetched and one that was used in an answer.

![The AI Bot Analytics dashboard in the TYPO3 backend](Documentation/Images/dashboard-ai-bot-analytics.png)

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+. Some widgets need TYPO3 v14. The
aggregation command needs MySQL or MariaDB.

Release notes live in [CHANGELOG.md](CHANGELOG.md).

## Installation

```bash
composer require b13/ai-bot-tracker
vendor/bin/typo3 extension:setup
```

Counting starts right away, for AI agents and unidentified automated clients on
HTML pages. With `b13/ai-bots-love-markdown` installed, Markdown deliveries are
counted too.

Run the aggregation once a day, from the scheduler or cron. Without it, the raw
table grows with every bot fetch:

```bash
vendor/bin/typo3 ai-bot-tracker:aggregate
```

Smoke test: `curl -A "ChatGPT-User/1.0" https://example.com/` and look for a
new row in `tx_ai_bot_tracker_count`.

**Before you call this done, walk the
[production checklist](Documentation/Installation.md#production-checklist).**
Behind a CDN, every number is a lower bound until bot requests bypass the
cache.

## Documentation

Start at [Documentation/Index.md](Documentation/Index.md).

| Chapter | What It Covers |
|---|---|
| [Installation](Documentation/Installation.md) | Setup, site set, aggregation job, production checklist, smoke test |
| [How It Works](Documentation/HowItWorks.md) | HTML and Markdown counting, bot identification, bot types, what is stored |
| [What the Numbers Mean](Documentation/WhatTheNumbersMean.md) | Unidentified clients, counting behind a CDN, fetched versus used |
| [Dashboard and Page Module](Documentation/DashboardAndPageModule.md) | Widgets, the preset dashboard, the Page module statistics and who sees them |
| [Configuration](Documentation/Configuration.md) | Site settings, the aggregation command, database tables |

## Development

```bash
composer install
composer test:unit
typo3DatabaseDriver=pdo_sqlite composer test:functional
```

The aggregation tests run on MySQL or MariaDB only; set the `typo3Database*`
environment variables accordingly.

## Security

Please report security issues to [security@b13.com](mailto:security@b13.com).
See [SECURITY.md](SECURITY.md) for the reporting process and what to expect.

## License

GPL-2.0-or-later—see [LICENSE](LICENSE).

## Credits

AI Bot Tracker was created by David Steeb and is maintained by
[b13 GmbH](https://b13.com/?utm_source=ai_bot_tracker&utm_medium=readme), Stuttgart, Germany.

[Find more TYPO3 extensions we have developed](https://b13.com/useful-typo3-extensions-from-b13-to-you?utm_source=ai_bot_tracker&utm_medium=readme)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
