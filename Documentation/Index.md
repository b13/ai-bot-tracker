# AI Bot Tracker for TYPO3

AI Bot Tracker counts how often AI agents and other bots fetch the pages of
your TYPO3 site, as regular HTML or as Markdown, and shows the numbers in
dashboard widgets and in the Page module: which bots come, which pages they
read, and how this changes over time.

Counting happens on the server. AI agents do not run JavaScript, so a tracking
pixel never sees them.

![The AI Bot Analytics dashboard: top bots, a timeline of fetches per day, top pages, and the shares of bot types, formats, and countries](Images/dashboard-ai-bot-analytics.png)

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+. Some widgets need TYPO3 v14; see
[Dashboard and Page Module](DashboardAndPageModule.md).

Release notes live in the [changelog](../CHANGELOG.md).

## Contents

| Chapter | What It Covers |
|---|---|
| [Installation](Installation.md) | Setup, site set, aggregation job, production checklist, smoke test |
| [How It Works](HowItWorks.md) | HTML and Markdown counting, bot identification, bot types, what is stored |
| [What the Numbers Mean](WhatTheNumbersMean.md) | Unidentified clients, counting behind a CDN, fetched versus used |
| [Dashboard and Page Module](DashboardAndPageModule.md) | Widgets, the preset dashboard, the Page module statistics and who sees them |
| [Configuration](Configuration.md) | Site settings, the aggregation command, database tables |

## Where to Start

**Setting it up for the first time?** Read [Installation](Installation.md) end
to end. The step people miss is the daily aggregation job—without it, the raw
table grows with every bot fetch.

**The numbers look too low?** Read
[Counting Behind a CDN](WhatTheNumbersMean.md#counting-behind-a-cdn). Pages
answered from a CDN cache never reach TYPO3.

**The numbers look too high, or full of tools you do not recognize?** Read
[Bot Types](HowItWorks.md#bot-types) and the `botTypes` setting in
[Configuration](Configuration.md#site-settings).
