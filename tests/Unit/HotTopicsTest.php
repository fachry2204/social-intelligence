<?php

namespace Tests\Unit;

use App\Services\HotTopics;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class HotTopicsTest extends TestCase
{
    public function test_rank_compares_equal_windows_deduplicates_and_excludes_future_or_unknown_dates(): void
    {
        $now = Carbon::parse('2026-11-07T12:00:00Z');
        $doc = fn ($id, $date, $kind = 'news') => ['id' => $id, 'text' => 'Banjir banjir yang', 'kind' => $kind, 'source' => $kind, 'url' => null, 'published_at' => $date];
        $topics = (new HotTopics)->rank([
            $doc('one', '2026-11-07T11:00:00Z', 'social'), $doc('one', '2026-11-07T11:00:00Z', 'social'),
            $doc('two', '2026-11-07T10:00:00Z'), $doc('old', '2026-11-06T10:00:00Z'),
            $doc('future', '2026-11-08T10:00:00Z'), $doc('missing-date', null), $doc('too-old', '2026-11-03T10:00:00Z'),
        ], $now);
        $this->assertCount(1, $topics);
        $this->assertSame('banjir', $topics[0]['topic']);
        $this->assertSame(2, $topics[0]['mentions']);
        $this->assertSame(1, $topics[0]['previous_mentions']);
        $this->assertSame(100.0, $topics[0]['change_percent']);
        $this->assertTrue($topics[0]['cross_channel']);
    }
}
