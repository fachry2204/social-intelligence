# Public social listening

The product now supports issue-based monitoring across public authors. It is not a complete replica of Drone Emprit and does not claim to index every public Instagram account.

## Use the application

1. Open Monitoring Projects and choose **Buat proyek isu**. A social connection is not required to create a project or import data.
2. Set platforms, keywords/phrases, hashtags, exclusions, optional author usernames, dates, and OR/AND matching.
3. Choose **Data & status** to import a public dataset or inspect query jobs. Download the CSV header template from this panel.
4. Choose **Koleksi publik** when the relevant API source is ready. This uses the credential account to query public content, not as an author filter.
5. Open the project's conversations and Overview to inspect posts, available engagement, source provenance, volume, hashtags, and a hashtag co-occurrence graph.

Matching is case-insensitive substring matching for phrases, exact normalized hashtag matching, and exact normalized usernames. OR accepts any configured rule; AND requires every keyword and hashtag plus membership in the target-account group if configured. Exclusions always reject a record. Dates apply to content publication time. Changes affect future ingestion; existing records remain available.

## Public sources

| Source | Implementation | External requirements / limits |
| --- | --- | --- |
| CSV public dataset | Operational without Meta login | Supply actual data and the provider name; import does not independently verify public visibility or provider rights |
| Instagram hashtag search | Implemented, approval-gated | Valid Unified Graph credential with instagram_basic; public-content feature approval and runtime API compatibility required; no global arbitrary caption search |
| Threads keyword search | Implemented, approval-gated | Valid Threads credential with threads_keyword_search and approved public search access |
| All-account Instagram keyword crawl | Unavailable | No global search collector is implemented; do not represent stored-dataset search as platform-wide search |
| Target-account full history | Unavailable | Usernames are relevance filters, not automatic full-account crawlers |

**Live Meta public collection has not succeeded with this application's credentials.** On 7 November 2026, the existing Instagram account credential was usable for owned-account data (445 stored posts at inspection). A read-only `ig_hashtag_search` probe for `jakarta` returned Meta code 10 / HTTP 400 (permission denied), before media collection. The denial is recorded in the source status. Unit/feature tests for public collection mock the API. Meta may reject the configured access path or limit results even when local flags are enabled.

The deployment intentionally starts with public approval flags false. After obtaining the corresponding approval in Meta, the operator can configure:

```dotenv
INSTAGRAM_PUBLIC_CONTENT_APPROVED=true
THREADS_KEYWORD_SEARCH_APPROVED=true
```

These flags record operator configuration, not automatic proof of approval. Configure only the sources actually approved. Clear Laravel config and restart queue workers after changes. For Threads, reconnect to grant the additional keyword scope. Approval flags cannot bypass Meta permissions or expand provider coverage.

Each query job requests up to 25 records per page and continues up to 3 pages. Additional provider pages result in **partial / page_limit_reached**, not complete platform coverage. Empty provider results do not mean the issue has no public discussion. Comments and replies are not collected by the public-search collector; the owned-account collector remains a separate feature.

Instagram hashtag requests reserve against a local 30-unique-hashtag/rolling-7-day ledger per credential, including attempted lookups. Provider quotas can be shared with other apps or tokens and may reject earlier. Do not use more credentials to circumvent quotas.

## CSV format

UTF-8 comma-separated CSV, optional UTF-8 BOM, exactly these headers:

```csv
platform,external_id,username,text,permalink,published_at,engagement
```

Maximum 2 MB / 1,000 data rows. Platforms are instagram and threads. IDs, content, HTTPS platform permalink, and publication date are required. Username and engagement may be empty; missing engagement stays null. Quote fields containing commas or newlines. Use ISO 8601 timestamps with a timezone. URLs cannot contain query parameters, fragments, or credentials. The server never fetches imported URLs.

The whole file is validated before insertion and committed atomically. Rules and exclusions are applied before insertion; duplicates by project/platform/external ID are skipped, preserving previous provenance. The result reports inserted, duplicate, and excluded counts. Posts retain provider name, import method and timestamp. No fixture posts or fabricated sentiment are added.

## Scheduling

Queue worker:

```powershell
D:\xampp\php\php.exe artisan queue:work database --sleep=3 --tries=1 --timeout=120
```

Scheduler:

```powershell
D:\xampp\php\php.exe artisan schedule:work
```

Only active public projects with auto-collection enabled, an eligible date range, a due interval and ready sources are queued. `php artisan listening:collect` runs the dispatch check once. Projects lacking external source access remain blocked; imports remain available. Automatic dispatch uses a per-project database lock and avoids active jobs.

## Interpretation

The hashtag map displays co-occurrence, not repost relationships, coordination, bot detection, or influence. Up to 15 unique tags per post, 40 top nodes and 100 edges are displayed. Volume and engagement refer to stored records and may duplicate the same post across independently configured projects. Sentiment remains UNANALYZED until the AI pipeline is implemented. The product does not yet provide a validated AI model, community detection, bot detection, anomaly alerts or automated intelligence reports.

## References

- [Meta Instagram API collection](https://www.postman.com/meta/instagram/documentation/6yqw8pt/instagram-api)
- [Meta Threads sample including keyword search](https://github.com/fbsamples/threads_api/blob/main/src/index.js)
- [Meta hashtag recent_media SDK edge](https://github.com/facebook/facebook-python-business-sdk/blob/main/facebook_business/adobjects/shadowighashtag.py)

## Verification

Feature tests cover cross-author imports without OAuth, ownership isolation, malformed-file rollback, platform URL validation, duplicate suppression, rules and dates, approval gates, public hashtag/keyword adapters, safe pagination, and error visibility. Genuine provider coverage must be verified against actual approved credentials.
