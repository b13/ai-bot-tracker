# What the Numbers Mean

The numbers count fetches that reached TYPO3, by clients that told the truth
about who they are. Every widget footer points out where that falls short. This
chapter explains the three notes and what you can do about them.

## Unidentified Fetches

The footer shows the share of fetches by `unknown` and `human` clients in the
widget's period. These are clients that could not be attributed to a known bot:
HTTP libraries, headless browsers, agents nobody has listed yet, and, on
Markdown pages, tools that send a browser user agent. See
[Bot Types](HowItWorks.md#bot-types).

**A sharp rise is marked.** The footer compares the share with the previous
period of the same length, for example the 30 days before the last 30 days. It
marks the share when it is at least 10 percentage points higher and the current
period has at least 20 fetches. Behind such a rise there is often a new crawler
or a client that disguises itself. The Top AI Bots widget usually shows which
name is new.

## Counting Behind a CDN

A CDN or caching proxy answers repeated requests from its cache. Those requests
never reach TYPO3 and are not counted. Behind a cache, every number in the
widgets is a **lower bound**.

**How a CDN is detected.** For every counted fetch, AI Bot Tracker looks for
the request headers a CDN adds when it forwards a request to the origin:

| CDN | Recognized By |
|---|---|
| Cloudflare | `CF-Ray` |
| CloudFront | `X-Amz-Cf-Id`, or `CloudFront` in `Via` |
| Fastly | `Fastly-FF` or `Fastly-Client-IP` |
| Akamai | `Akamai-Origin-Hop` |
| Varnish | `X-Varnish`, or `varnish` in `Via` |

The result is stored in the `cdn` column. When at least 5 % of the fetches in a
widget's period came through a CDN, the footer marks the numbers as a lower
bound and names the CDN. The threshold keeps a single request with a stray
header from triggering the note.

**What to do.** Let bot requests bypass the cache, then set
`ai_bot_tracker.cdn.bypassConfigured: true` for the site. The note disappears.
With "All sites" selected in a widget, it disappears only when every site sets
the setting.

The user agent tokens in the examples below cover the most common AI agents.
Extend the list as needed. Unidentified clients are still answered from the
cache, so `unknown` stays a lower bound behind a CDN even with a bypass rule.

**Cloudflare**—create a Cache Rule with the action "Bypass cache":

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

**Markdown behind a CDN.** For Markdown deliveries of
`b13/ai-bots-love-markdown`, also set `ai_bots_love_markdown.cacheable: false`,
so that the CDN does not cache the Markdown responses.

**What a bypass costs.** Bot requests then hit TYPO3 every time. TYPO3 still
answers most of them from its own page cache, which AI Bot Tracker counts, so
the extra load is usually small. On a site with heavy crawler traffic, check
the server load after you switch it on.

## Fetched Does Not Mean Used

A fetch shows that a bot read the page. It does not show that the content
appears in an answer, a search result, or a training set. Some agents fetch a
page because a person asked about it right now (`ChatGPT-User`,
`Claude-User`, `Perplexity-User`); others crawl for an index or for training.
The bot name tells you which kind it was, not what happened afterward.
