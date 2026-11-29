<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ConversationMap
{
    public function build(Collection $posts): array
    {
        $frequencies = [];
        $pairs = [];
        foreach ($posts as $post) {
            // A link means only co-occurrence in a stored post, never coordination or a social relationship.
            $tags = collect($post->hashtags ?? [])->map(fn ($v) => mb_strtolower(ltrim($v, '#')))->filter()->unique()->take(15)->sort()->values();
            foreach ($tags as $tag) {
                $frequencies[$tag] = ($frequencies[$tag] ?? 0) + 1;
            }
            for ($i = 0; $i < $tags->count(); $i++) {
                for ($j = $i + 1; $j < $tags->count(); $j++) {
                    $key = $tags[$i].'|'.$tags[$j];
                    $pairs[$key] = ($pairs[$key] ?? 0) + 1;
                }
            }
        }
        arsort($frequencies);
        $top = array_slice($frequencies, 0, 40, true);
        arsort($pairs);
        $edges = [];
        foreach ($pairs as $key => $weight) {
            [$source, $target] = explode('|', $key, 2);
            if (isset($top[$source], $top[$target])) {
                $edges[] = compact('source', 'target', 'weight');
            }
            if (count($edges) >= 100) {
                break;
            }
        }

        return ['nodes' => collect($top)->map(fn ($count, $name) => ['id' => $name, 'name' => '#'.$name, 'value' => $count])->values(), 'edges' => $edges,
            'method' => 'Hashtag co-occurrence in collected posts; max 40 nodes, 100 edges, 15 unique hashtags per post. Links do not establish coordination or account relationships.'];
    }
}
