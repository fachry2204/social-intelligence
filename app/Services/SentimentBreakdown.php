<?php

namespace App\Services;

final class SentimentBreakdown
{
    /** Missing analyses must never silently become neutral or uncertain classifications. */
    public function count(iterable $labels): array
    {
        $counts = array_fill_keys(['POSITIVE', 'NEGATIVE', 'NEUTRAL', 'MIXED', 'UNCERTAIN', 'UNANALYZED'], 0);
        foreach ($labels as $label) {
            $key = is_string($label) && array_key_exists($label, $counts) ? $label : 'UNANALYZED';
            $counts[$key]++;
        }

        return $counts;
    }
}
