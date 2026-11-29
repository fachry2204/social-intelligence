<?php

namespace Tests\Unit;

use App\Services\SentimentBreakdown;
use PHPUnit\Framework\TestCase;

class SentimentBreakdownTest extends TestCase
{
    public function test_missing_or_invalid_analyses_are_not_fabricated_classifications(): void
    {
        $counts = (new SentimentBreakdown)->count([null, 'UNKNOWN', false, 'UNCERTAIN', 'NEUTRAL', 'POSITIVE', 'NEGATIVE', 'MIXED', 'POSITIVE']);
        $this->assertSame(3, $counts['UNANALYZED']);
        $this->assertSame(1, $counts['NEUTRAL']);
        $this->assertSame(1, $counts['UNCERTAIN']);
        $this->assertSame(2, $counts['POSITIVE']);
        $this->assertSame(9, array_sum($counts));
    }

    public function test_no_records_means_no_claimed_sentiment(): void
    {
        $counts = (new SentimentBreakdown)->count([]);
        $this->assertSame(0, array_sum($counts));
    }
}
