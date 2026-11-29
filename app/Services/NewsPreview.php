<?php

namespace App\Services;

use App\Models\NewsArticle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class NewsPreview
{
    public function forArticle(NewsArticle $article): array
    {
        $key = 'news-preview:v4:'.$article->url_hash;
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $result = (function () use ($article) {
            $empty = ['image_url' => null, 'description' => null, 'preview_status' => 'unavailable'];
            if (parse_url($article->url, PHP_URL_HOST) !== 'news.google.com') {
                return $empty;
            }
            $sourceKey = 'news-publisher:v1:'.$article->url_hash;
            $url = Cache::get($sourceKey) ?: $article->url;
            $decoded = false;
            try {
                for ($hop = 0; $hop < 4; $hop++) {
                    $response = $this->request($url);
                    if ($response->redirect()) {
                        $next = $response->header('Location');
                        if (! is_string($next)) {
                            return $empty;
                        }
                        if (str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
                            $next = 'https://'.parse_url($url, PHP_URL_HOST).$next;
                        }
                        $url = $next;

                        continue;
                    }
                    if (! $response->successful() || ! str_contains(strtolower($response->header('Content-Type') ?? ''), 'text/html')) {
                        return $empty;
                    }
                    if (! $decoded && parse_url($url, PHP_URL_HOST) === 'news.google.com') {
                        $decoded = true;
                        $publisherUrl = $this->publisherUrl($article, $response->body());
                        if ($publisherUrl) {
                            Cache::put($sourceKey, $publisherUrl, now()->addDay());
                            $url = $publisherUrl;

                            continue;
                        }
                    }

                    return $this->metadata($response->body(), $url);
                }
            } catch (\Throwable $e) {
                // Optional previews never leak provider payloads or exception text.
            }

            return $empty;
        })();
        Cache::put($key, $result, $result['image_url'] ? now()->addHours(12) : now()->addSeconds(45));

        return $result;
    }

    private function request(string $url, ?array $form = null): Response
    {
        $ips = $this->publicAddresses($url);
        if (! $ips) {
            throw new \RuntimeException('preview_address_rejected');
        }
        $host = parse_url($url, PHP_URL_HOST);
        $request = Http::withoutRedirecting()->connectTimeout(5)->timeout(10)->retry(2, 500, fn ($error) => $error instanceof ConnectionException, throw: false)
            ->withHeaders(['Accept' => 'text/html,application/json', 'User-Agent' => 'SocialIntelligence/1.0 NewsPreview'])
            ->withOptions(['proxy' => '', 'curl' => [CURLOPT_RESOLVE => [$host.':443:'.implode(',', array_map(fn ($ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $ips))]],
                'on_headers' => function ($response) {
                    if ((int) $response->getHeaderLine('Content-Length') > 2 * 1024 * 1024) {
                        throw new \RuntimeException('preview_too_large');
                    }
                },
                'progress' => function ($total, $downloaded) {
                    if ($downloaded > 2 * 1024 * 1024) {
                        throw new \RuntimeException('preview_too_large');
                    }
                }]);
        $response = $form === null ? $request->get($url) : $request->asForm()->post($url, $form);
        if (strlen($response->body()) > 2 * 1024 * 1024) {
            throw new \RuntimeException('preview_too_large');
        }

        return $response;
    }

    private function publisherUrl(NewsArticle $article, string $html): ?string
    {
        // Public redirect protocol reference: github.com/dariandanciu/google-news-url-decoder.
        // This is an undocumented Google endpoint: no retries on blocks or rate limits.
        if (! preg_match('~/articles/([a-zA-Z0-9_-]{20,2048})~', parse_url($article->url, PHP_URL_PATH) ?? '', $id)
            || ! preg_match('/data-n-a-sg="([^"]{1,256})"/', $html, $signature)
            || ! preg_match('/data-n-a-ts="([0-9]{1,15})"/', $html, $timestamp)) {
            return null;
        }
        $context = [['X', 'X', ['X', 'X'], null, null, 1, 1, 'US:en', null, 1, null, null, null, null, null, 0, 1], 'X', 'X', 1, [1, 1, 1], 1, 1, null, 0, 0, null, 0];
        $payload = json_encode(['garturlreq', $context, $id[1], (int) $timestamp[1], html_entity_decode($signature[1], ENT_QUOTES | ENT_HTML5)]);
        $response = $this->request('https://news.google.com/_/DotsSplashUi/data/batchexecute?rpcids=Fbv4je', ['f.req' => json_encode([[['Fbv4je', $payload, null, 'generic']]])]);
        if (! $response->successful()) {
            return null;
        }
        foreach (explode("\n", $response->body()) as $line) {
            $rows = json_decode($line, true);
            if (! is_array($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                if (! is_array($row) || ($row[1] ?? null) !== 'Fbv4je' || ! is_string($row[2] ?? null)) {
                    continue;
                }
                $decoded = json_decode($row[2], true);
                $url = $decoded[1] ?? null;
                if (($decoded[0] ?? null) !== 'garturlres' || ! is_string($url) || ! $this->publicAddresses($url)) {
                    continue;
                }
                // Resolve only to this record's declared publisher, never unrelated links.
                $publisher = strtolower($article->publisher_domain ?? '');
                $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
                if ($publisher !== '' && ($host === $publisher || str_ends_with($host, '.'.$publisher))) {
                    return $url;
                }
            }
        }

        return null;
    }

    public function publicAddresses(string $url): array
    {
        if (strlen($url) > 4096 || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null
            || ! in_array(parse_url($url, PHP_URL_PORT), [null, 443], true)) {
            return [];
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || ! preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', $host)
            || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return [];
        }
        $ips = $this->resolve($host);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
                || str_starts_with($ip, '169.254.') || str_starts_with($ip, '100.64.')) {
                return [];
            }
        }

        return $ips;
    }

    protected function resolve(string $host): array
    {
        return array_values(array_unique(array_merge(gethostbynamel($host) ?: [], array_column(dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'))));
    }

    public function metadata(string $html, string $pageUrl): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument;
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $values = [];
            foreach ($dom->getElementsByTagName('meta') as $meta) {
                $key = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
                $values[$key] ??= $meta->getAttribute('content');
            }
            // Google may return its generic landing page instead of article metadata.
            // Never present the Google News logo or site description as article content.
            if (preg_match('/^Google News(?:\s*[-–|].*)?$/i', trim($values['og:title'] ?? ''))
                || str_contains($values['og:description'] ?? '', 'aggregated from sources all over the world by Google News')) {
                return ['image_url' => null, 'description' => null, 'preview_status' => 'unavailable'];
            }
            $image = $values['og:image'] ?? $values['twitter:image'] ?? null;
            if ($image && str_starts_with($image, '//')) {
                $image = 'https:'.$image;
            } elseif ($image && str_starts_with($image, '/')) {
                $image = 'https://'.parse_url($pageUrl, PHP_URL_HOST).$image;
            }
            $image = $image && $this->publicAddresses($image) ? $image : null;
            $description = trim(strip_tags($values['og:description'] ?? $values['description'] ?? ''));

            return ['image_url' => $image, 'description' => $description ? mb_substr($description, 0, 400) : null,
                'preview_status' => $image || $description ? 'available' : 'unavailable'];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
