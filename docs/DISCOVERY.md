# Social Media, Berita Online, Hot Topik

This update replaces account-centric discovery with three public discovery menus:

- `/social-media`: Instagram, Facebook, Threads, TikTok, and X.
- `/berita-online`: live cross-publisher headline search and stored article links.
- `/hot-topik`: ranked candidate topics in the observed public social/news dataset.

Old Search Intelligence, Instagram, Threads, All Mentions, Comment Intelligence, Account Intelligence, and Trending Topics navigation entries have been removed. Their former URLs redirect to the corresponding new public page. Source configuration no longer exposes the owned-account sync button. Existing owned-account data is retained in the database, but hidden from live projects, dashboards, social discovery, and Hot Topik. Local/testing synthetic fixtures remain available only when demo mode is explicitly enabled.

## Social Media

The result list searches collected/imported public posts across five platforms, within the current user's public projects. Keyword text search, platform selection, project selection and pagination are supported. It does not query a user's private or owned-account-only dataset.

The **Cari** action now also checks source availability via `POST /api/discovery/social/search`. A visible status panel names the submitted query, stored-result count and outcome per platform. For an active selected project with an approved ready source and an exact matching saved query, only that query/platform is queued. Instagram requires an explicit #hashtag; the app does not silently reinterpret a free-text keyword as a hashtag. Search does not rewrite project rules or manufacture results when a provider is unavailable. Pending collection jobs are polled every 3 seconds for up to about 2 minutes; results refresh as they arrive. Blocked sources display their reason, including the safe last Meta denial code where available.

Native search links open the selected keyword on Instagram, Facebook, Threads, TikTok and X. They are labeled as external platform searches; platform login may be required. Results viewed there are not automatically ingested or represented as local results.

Public project/import support now accepts all five platforms. Supported canonical permalink hosts are checked per platform. Import rules, provenance, time windows and duplicate suppression still apply. Direct public API collectors remain implemented only for Instagram hashtag search and Threads keyword search, gated by source readiness. There is no live Facebook/TikTok/X collection adapter or global full-platform crawl. Supply actual external datasets via CSV until a provider adapter is connected.

## Berita Online

### Dated table collection (8 November update)

The page displays a paginated table with **Lihat Link** buttons, publication dates (UTC), collection timestamps, and cards for unique article total, publisher count, selected period and processed source requests. Page size is 25/50/100; this controls display, not the total collection size.

Choose publication dates and **Ambil Berita**. An asynchronous `news_collections` run fetches one window per job. If the provider returns at least 100 items, the requested window is split into two, recursively down to one day. Parsed feed results are no longer truncated at 100. Every returned publication timestamp is locally filtered to the exact requested UTC dates. Duplicate links across parent/child requests are counted once per run.

There is no 100-article total cap. Google News RSS remains a bounded search index without exhaustive pagination. A single day still returning 100 or more is marked **partial** and named in the UI. Unknown publication dates are excluded from ranged results and flagged. Completion means the planned feed requests finished, not that every news article was indexed. Ranges may span up to 3660 days per run; broad ranges can take a long time.

The UI polls every 3 seconds. Failures preserve windows and results and expose **Lanjutkan pengambilan**. Repeated starts of the same active query/range reuse its run. Leaving the page stops UI polling but not server collection. The queue worker must remain running.

`GET /api/discovery/news/collections/{id}` returns scoped progress; `POST /api/discovery/news/collections/{id}/resume` resumes paused work. The news GET accepts `from`, `to`, `collection`, and `per_page`, and returns full-filter metrics independent of pagination.

The application fetches RSS headline metadata from a fixed Google News origin, using the Indonesian edition (`hl=id`, `gl=ID`, `ceid=ID:id`). Empty query fetches current headline links; keyword query uses its news search feed. This is not comprehensive indexing of all publishers or complete article text search. It covers results returned by that provider only.

The provider generally returns up to 100 links per request; dated collections combine multiple requests. Cache TTL is 5 minutes and fetch timeout is 18 seconds. Each record contains title, provider, publisher, publisher domain, publication date if supplied, collection time, and a Google News article link. Links open Google News and then the publisher. Full article bodies/images are not scraped or copied. Duplicate links are keyed per user by URL hash. Separate user visibility is enforced on all reads. Refresh requests are limited to 10 per minute; errors preserve stored data and return a visible 503 reason.

RSS parsing rejects DTDs/entities and disables external network entity resolution. Fetches do not follow redirects. Returned article links must use HTTPS `news.google.com`; publisher-domain values are displayed as metadata and are never fetched by the server. The user's retention setting also applies to stored news articles.

## Hot Topik

Opening the page refreshes news (subject to source caching) then computes candidates from the latest stored 48 hours. Current volume uses the latest 24 hours and comparison uses the preceding 24 hours. Future/unknown publication dates are not counted.

Social records are deduplicated by platform/external ID across projects. News records are deduplicated by URL. A title syndication appearing at different URLs can count as multiple news documents; counts are document counts, not distinct people or original stories.

The current algorithm counts unique meaningful words per document, removing a small Indonesian/English stopword list and publisher suffixes. It considers at most 40 words per document. A candidate requires at least two current documents. Ranking is by current volume, then source count. Each card shows social/news counts, source count, comparison growth (null if there is no prior-period baseline), and up to four evidence links. A cross-channel badge appears only when both public social records and news contribute.

This is a transparent lexical candidate ranking, not semantic AI story clustering, an estimate of all internet conversations, or proof of global popularity. It is capped at 3,000 latest social records and 1,000 news records in the 48-hour window, producing up to 20 candidates. Empty social coverage is displayed explicitly; owned-account posts cannot fill that gap.

## APIs

- `GET /api/discovery/social?q=&platform=&project=&page=`
- `GET /api/discovery/news?q=&publisher=&page=`
- `POST /api/discovery/news/refresh` with optional JSON `q`
- `GET /api/discovery/hot`

All require the existing authenticated session. POST requests require CSRF protection. News refresh transmits the entered query to Google News.

## Verification

The local server retrieved 38 genuine headline links in a live feed check on 7 November 2026. Automated tests verify source errors, RSS security, deduplication, tenant boundaries, hiding owned-account records, five-platform discovery, news retention, and cross-channel topic counts. API adapters for social networks are not made operational merely by adding platform menu entries.
