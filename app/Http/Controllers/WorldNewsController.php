<?php

namespace App\Http\Controllers;

use App\Exceptions\PlatformApiException;
use App\Services\OnlineNews;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorldNewsController extends Controller
{
    private const EDITIONS = [
        'WORLD' => ['Seluruh dunia', 'US', 'en-US'],
        'ID' => ['Indonesia', 'ID', 'id'], 'MY' => ['Malaysia', 'MY', 'ms'],
        'SG' => ['Singapura', 'SG', 'en-SG'], 'PH' => ['Filipina', 'PH', 'en-PH'],
        'TH' => ['Thailand', 'TH', 'th'], 'VN' => ['Vietnam', 'VN', 'vi'],
        'JP' => ['Jepang', 'JP', 'ja'], 'KR' => ['Korea Selatan', 'KR', 'ko'],
        'IN' => ['India', 'IN', 'en-IN'], 'AU' => ['Australia', 'AU', 'en-AU'],
        'US' => ['Amerika Serikat', 'US', 'en-US'], 'GB' => ['Britania Raya', 'GB', 'en-GB'],
        'CA' => ['Kanada', 'CA', 'en-CA'], 'FR' => ['Prancis', 'FR', 'fr'],
        'DE' => ['Jerman', 'DE', 'de'], 'BR' => ['Brasil', 'BR', 'pt-BR'],
        'MX' => ['Meksiko', 'MX', 'es-419'], 'ZA' => ['Afrika Selatan', 'ZA', 'en-ZA'],
        'SA' => ['Arab Saudi', 'SA', 'ar'], 'TR' => ['Turki', 'TR', 'tr'],
    ];

    public function __invoke(Request $request, OnlineNews $news)
    {
        $filters = $request->validate([
            'edition' => ['sometimes', 'required', 'string', Rule::in(array_keys(self::EDITIONS))],
            'q' => 'nullable|string|max:150',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $edition = $filters['edition'] ?? 'WORLD';
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $query = trim($filters['q'] ?? '');
        $timezone = $request->validate(['tz' => 'nullable|in:UTC,WIB'])['tz'] ?? 'UTC';
        $timezone = $timezone === 'WIB' ? 'Asia/Jakarta' : 'UTC';
        $hasKeyword = $query !== '';
        if ($hasKeyword && $from) {
            $query .= ' after:'.\Carbon\CarbonImmutable::parse($from, 'UTC')->subDay()->toDateString();
        }
        if ($hasKeyword && $to) {
            $query .= ' before:'.\Carbon\CarbonImmutable::parse($to, 'UTC')->addDay()->toDateString();
        }
        $query = trim($query);
        [, $country, $language] = self::EDITIONS[$edition];
        $editions = array_map(fn ($entry) => $entry[0], self::EDITIONS);
        try {
            $feed = $news->feed(providerQuery: $query, country: $country, language: $language, world: $edition === 'WORLD' && $query === '');
        } catch (PlatformApiException) {
            return response()->json(['message' => 'Feed berita untuk edisi ini sedang tidak tersedia.', 'editions' => $editions], 503);
        }

        $items = collect($feed['items'])->filter(function ($item) use ($from, $to) {
            if (! $from && ! $to) {
                return true;
            }
            $day = substr($item['published_at'] ?? '', 0, 10);

            return $day !== '' && (! $from || $day >= $from) && (! $to || $day <= $to);
        })->unique('url')->values();

        return ['items' => $items, 'total' => $items->count(), 'editions' => $editions, 'edition' => $edition];
    }
}
