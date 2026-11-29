<?php

namespace Tests\Unit;

use App\Services\ConversationMap;
use PHPUnit\Framework\TestCase;

class ConversationMapTest extends TestCase
{
    public function test_edges_count_co_occurrence_once_per_post_and_do_not_include_self_links(): void
    {
        $result = (new ConversationMap)->build(collect([
            (object) ['hashtags' => ['Jakarta', 'transportasi', 'jakarta']],
            (object) ['hashtags' => ['jakarta', 'transportasi']],
            (object) ['hashtags' => ['separate']],
        ]));
        $this->assertSame([['source' => 'jakarta', 'target' => 'transportasi', 'weight' => 2]], $result['edges']);
        $this->assertSame(2, $result['nodes']->firstWhere('id', 'jakarta')['value']);
        $this->assertCount(3, $result['nodes']);
    }
}
