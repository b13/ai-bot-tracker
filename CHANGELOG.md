# Changelog

All notable changes to `b13/ai-bot-tracker` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.2] — 2026-12-08

### Changed

- **Release notes in the TER.** The upload comment of a TER release is now
  taken from the notes of the GitHub release. Before, a release created on
  GitHub showed the message of the tagged commit.

### Documentation

- **Links to View Tracker and View Tracker Pro.** The README and the
  documentation link View Tracker and View Tracker Pro on b13.com.

## [1.1.1] — 2026-12-07

### Changed

- **Package links point to the documentation on b13.com.** The "Docs" link on
  Packagist and the manual link in the TER open the documentation page of the
  extension on b13.com, and the Packagist homepage is the extension page
  instead of the b13 start page.

### Documentation

- **Dashboard screenshot without a dark corner.** The rounded corner of the
  module frame in the dashboard screenshot is now transparent, so it no longer
  shows as a dark spot on light backgrounds.

## [1.1.0] — 2026-12-07

**Upgrade notes.** Check these points when you update to this release:

- **Run the database schema update** (`typo3 extension:setup` or the Install
  Tool's "Analyze Database Structure"). The raw table gets the columns
  `format` and `cdn`. Existing rows are marked as Markdown.
- **Decide which bots to count on HTML pages.** HTML counting is on by
  default for AI agents and unidentified automated clients. Search engines and
  other bots are off. See "Site Settings" in
  [Documentation/Configuration.md](Documentation/Configuration.md).

### Added

- **HTML pages fetched by AI agents are counted.** Most AI agents fetch the
  regular HTML page, not a Markdown version. A frontend middleware now counts
  these requests too, also when the page comes from the TYPO3 page cache.
  Each row records whether HTML or Markdown was delivered.
- **Unidentified automated clients are counted.** Requests that look
  automated but match no known bot are stored with the bot type `unknown`.
- **HTML vs. Markdown widget.** A doughnut chart shows how many pages bots
  fetched in each format over the last 30 days (TYPO3 v14).
- **Widgets show what the numbers do not cover.** Each widget footer,
  including the single page widget, shows the share of fetches that cannot be
  attributed to a known bot, marks a sharp rise of that share against the
  previous period, and notes that a fetch does not mean the content was used
  in an answer. The notes take one short line; hover over a note for the full
  explanation.
- **CDN detection.** When requests come through Cloudflare, CloudFront,
  Fastly, Akamai, or Varnish, the widgets mark the numbers as a lower bound,
  because pages answered from the cache are not counted. Set
  `ai_bot_tracker.cdn.bypassConfigured` once bot requests bypass the cache.
  The notice links to the bypass examples in the documentation.
- **German labels** for all widgets, the dashboard preset, and the Page module.
- **Documentation.** Five chapters in `Documentation/` replace the long
  README, and `SECURITY.md` describes how to report a vulnerability.

### Changed

- **`b13/ai-bots-love-markdown` is optional.** Without it, the extension
  counts HTML pages only. With it, Markdown deliveries are counted as before.
- **Known AI agents are matched first.** A list of AI agent tokens (ChatGPT,
  Claude, Perplexity, Gemini, Mistral, Meta, Amazon, and others) is checked
  before `matomo/device-detector`, and plain browser user agents skip the
  detector entirely.
- **Smaller Page module block.** The statistics above the page content take
  two lines instead of two tables: the total, a small bar chart of the last
  seven days with their sum, and the most active bots. Dates, daily numbers,
  and bot types show on hover.

### Fixed

- **No warning without a backend user.** The timeline data provider no
  longer reads the backend user when it is built, only when it formats chart
  labels. Building it from the CLI or in tests no longer triggers a warning.
  The same applies to the single page widget.
- **The Page module works on every database.** The statistics block grouped
  fetches by day with MySQL date functions, which broke the Page module on
  SQLite and PostgreSQL for every page with fetches. Days now follow the PHP
  time zone instead of the database's.
- **Top AI Bots is ordered by hits.** The widget sorted the bots by name
  instead of by the number of fetches.
- **Page module statistics fit together and are translated.** The bot list
  covers the last seven days, like the table of days next to it, instead of
  whatever the raw table still held. The days also count fetches the
  aggregation has already moved to the hourly table. Labels and dates follow
  the backend user's language.

## [1.0.0] — 2026-06-17

First release. Counts Markdown deliveries of `b13/ai-bots-love-markdown` by
bot, bot type, page, language, and country, rolls the data up into hourly,
daily, and monthly tables, and shows it in dashboard widgets for TYPO3 v13
and v14.

[Unreleased]: https://github.com/b13/ai-bot-tracker/compare/1.1.2...HEAD
[1.1.2]: https://github.com/b13/ai-bot-tracker/compare/1.1.1...1.1.2
[1.1.1]: https://github.com/b13/ai-bot-tracker/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/b13/ai-bot-tracker/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/b13/ai-bot-tracker/releases/tag/1.0.0
