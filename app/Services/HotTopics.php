<?php

namespace App\Services;

use Carbon\Carbon;

class HotTopics
{
    public function rank(iterable $documents, Carbon $now): array
    {
        $topics = [];
        $stop = array_flip(explode(' ', 'yang dengan untuk dari pada dalam karena kepada oleh adalah bahwa akan sudah belum tidak bisa juga lebih saat hari baru ini itu dan atau tapi para telah jadi menjadi serta atas sebagai hingga antara tentang setelah sebelum ke di ada agar kini apa bagaimana kapan siapa mengapa the and for with this that from have news berita online video foto terbaru terkini update breaking live indonesia com www https http'));
        foreach ($documents as $doc) {
            if (empty($doc['published_at'])) {
                continue;
            }
            $date = Carbon::parse($doc['published_at']);
            if ($date->gt($now) || $date->lt($now->copy()->subHours(48))) {
                continue;
            }
            $current = $date->gte($now->copy()->subHours(24));
            $text = mb_strtolower($doc['text']);
            preg_match_all('/[\pL][\pL\pN_]{3,}/u', $text, $tokens);
            $terms = collect($tokens[0])->reject(fn ($term) => isset($stop[$term]))->unique()->take(40);
            foreach ($terms as $term) {
                $topics[$term] ??= ['topic' => $term, 'current' => [], 'previous' => [], 'social' => [], 'news' => [], 'sources' => [], 'evidence' => []];
                if (! $current) {
                    $topics[$term]['previous'][$doc['id']] = true;

                    continue;
                }
                $topics[$term]['current'][$doc['id']] = true;
                $topics[$term][$doc['kind']][$doc['id']] = true;
                $topics[$term]['sources'][$doc['source']] = true;
                if (count($topics[$term]['evidence']) < 4) {
                    $topics[$term]['evidence'][$doc['id']] = ['title' => mb_substr($doc['text'], 0, 180), 'url' => $doc['url'], 'kind' => $doc['kind'], 'source' => $doc['source'], 'published_at' => $date->toIso8601String()];
                }
            }
        }

        return collect($topics)->filter(fn ($topic) => count($topic['current']) >= 2)->map(function ($topic) {
            $current = count($topic['current']);
            $previous = count($topic['previous']);

            return ['topic' => $topic['topic'], 'mentions' => $current, 'previous_mentions' => $previous, 'social_mentions' => count($topic['social']), 'news_mentions' => count($topic['news']),
                'source_count' => count($topic['sources']), 'change_percent' => $previous ? round(($current - $previous) / $previous * 100, 1) : null,
                'cross_channel' => count($topic['social']) > 0 && count($topic['news']) > 0, 'evidence' => array_values($topic['evidence'])];
        })->sort(fn ($a, $b) => [$b['mentions'], $b['source_count']] <=> [$a['mentions'], $a['source_count']])->take(20)->values()->all();
    }
}
