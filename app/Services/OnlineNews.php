<?php

namespace App\Services;

use App\Exceptions\PlatformApiException;
use App\Models\NewsArticle;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OnlineNews
{
    public function collect(int $userId, ?string $query = null, ?string $from = null, ?string $to = null): array
    {
        $query = trim($query ?? '');
        $providerQuery = $query;
        if ($query !== '' && $from && $to) {
            $providerQuery = trim($query.' after:'.Carbon::parse($from)->subDay()->toDateString().' before:'.Carbon::parse($to)->addDay()->toDateString());
        }
        $feed = $this->feed($providerQuery);
        $ids = [];
        $unknownDates = 0;
        foreach ($feed['items'] as $item) {
            if ($from && $to) {
                if (! $item['published_at']) {
                    $unknownDates++;

                    continue;
                }
                $published = Carbon::parse($item['published_at']);
                if ($published->lt(Carbon::parse($from, 'UTC')->startOfDay()) || $published->gt(Carbon::parse($to, 'UTC')->endOfDay())) {
                    continue;
                }
            }
            $article = NewsArticle::updateOrCreate(['user_id' => $userId, 'url_hash' => hash('sha256', $item['url'])],
                $item + ['provider' => 'Google News RSS', 'query' => $query ?: null]);
            $ids[] = $article->id;
        }

        $ids = array_values(array_unique($ids));

        return ['ids' => $ids, 'count' => count($ids), 'provider_count' => $feed['provider_count'], 'unknown_dates' => $unknownDates,
            'supports_date_partition' => $query !== '',
            'provider' => 'Google News RSS', 'cached_for_seconds' => 300,
            'scope' => 'Tautan yang tersedia dalam indeks Google News. Koleksi rentang tanggal dibagi menjadi beberapa permintaan jika hasil sumber penuh; cakupan seluruh internet tidak dijamin.'];
    }

    public function feed(string $providerQuery = '', string $country = 'ID', string $language = 'id', bool $world = false): array
    {
        $path = $world ? 'rss/headlines/section/topic/WORLD' : ($providerQuery === '' ? 'rss' : 'rss/search');
        $cacheKey = 'online-news:v3:'.hash('sha256', json_encode([$path, $providerQuery, $country, $language]));

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($providerQuery, $path, $country, $language) {
            try {
                $response = Http::timeout(18)->connectTimeout(5)->withoutRedirecting()
                    ->retry(2, 750, fn ($error) => $error instanceof ConnectionException, throw: false)->get('https://news.google.com/'.$path,
                        array_filter(['q' => $providerQuery, 'hl' => $language, 'gl' => $country, 'ceid' => $country.':'.explode('-', $language)[0]]));
            } catch (\Throwable $e) {
                throw new PlatformApiException('news_network_error');
            }
            if (! $response->successful() || strlen($response->body()) > 2 * 1024 * 1024) {
                throw new PlatformApiException('news_provider_unavailable', $response->status());
            }
            // External entities and DTDs are never accepted or resolved.
            if (stripos($response->body(), '<!DOCTYPE') !== false || stripos($response->body(), '<!ENTITY') !== false) {
                throw new PlatformApiException('news_invalid_feed');
            }
            $previous = libxml_use_internal_errors(true);
            try {
                $xml = simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
                if ($xml === false || ! isset($xml->channel)) {
                    throw new PlatformApiException('news_invalid_feed');
                }
                $records = [];
                foreach ($xml->channel->item as $item) {
                    $url = (string) $item->link;
                    if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'news.google.com' || parse_url($url, PHP_URL_USER)) {
                        continue;
                    }
                    $title = trim(html_entity_decode(strip_tags((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($title === '') {
                        continue;
                    }
                    $published = null;
                    try {
                        $published = (string) $item->pubDate !== '' ? Carbon::parse((string) $item->pubDate)->utc()->toIso8601String() : null;
                    } catch (\Throwable $e) {
                    }
                    $publisher = trim(strip_tags((string) $item->source));
                    $publisherUrl = (string) ($item->source['url'] ?? '');
                    $records[] = ['url' => $url, 'title' => mb_substr($title, 0, 1000), 'publisher' => mb_substr($publisher, 0, 190) ?: null,
                        'publisher_domain' => mb_substr(strtolower(parse_url($publisherUrl, PHP_URL_HOST) ?? ''), 0, 190) ?: null,
                        'published_at' => $published, 'collected_at' => now()->toIso8601String()];
                }

                return ['items' => $records, 'provider_count' => count($xml->channel->item)];
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        });
    }
}
