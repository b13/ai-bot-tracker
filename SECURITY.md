# Security Policy

## Reporting a Vulnerability

Please report security issues to **[security@b13.com](mailto:security@b13.com)**,
not to the public issue tracker and not through any other public channel.

Helpful in a report:

- The extension version and the TYPO3 version
- What an attacker can do, and what access they need to do it
- Steps to reproduce, or a proof of concept
- Whether the issue is already public anywhere

If you would like to encrypt your report, ask us for a key first.

## What to Expect

We read every report and reply to it. You will hear back from us with an
assessment of the finding, and we agree a disclosure date with you before
anything is published.

We do not publish fixed response times. We would rather answer you quickly than
name a deadline we might miss—if a date matters for your own disclosure
process, say so in your report and we will agree one with you.

We publish a fix before we describe the issue, and we credit reporters who want
to be credited.

## Supported Versions

Security fixes go into the current minor release of each supported major
version. There are no backports to majors that have reached their end of
support. The TYPO3 versions the extension supports are declared in
`composer.json`.

## Data This Extension Handles

Worth knowing when you assess the impact of a finding:

- **No IP addresses and no full user agents are stored.** Per counted fetch,
  the extension stores the page ID, a bot name and bot type derived from the
  user agent, the time, a two-letter language from `Accept-Language`, a country
  code if a country package of View Tracker is installed, the format, and the
  name of a detected CDN.
- **Every frontend request passes through a middleware** that reads request
  headers (`User-Agent`, `Accept-Language`, and CDN headers such as `CF-Ray`)
  and writes one database row for a counted fetch. All of these headers are set
  by the client. Anyone can make a request look like an AI agent, so the
  numbers can be inflated by design; a way to do more than that through these
  headers, such as writing arbitrary data or breaking page delivery, is a
  finding worth reporting.
- **The statistics are shown to backend users**: in dashboard widgets, and in
  the Page module, where site settings can limit the audience to admins or to
  backend user groups. Bot numbers shown to a backend user who should not see
  them under these settings are a finding.
- **The aggregation command** runs on the command line and writes only to the
  extension's own tables.

## Scope

In scope: the code in this repository.

Out of scope: vulnerabilities in TYPO3 core (report those to the
[TYPO3 Security Team](https://typo3.org/help/security-advisories)) or in a
third-party extension, including `matomo/device-detector`.
