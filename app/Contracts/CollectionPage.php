<?php

namespace App\Contracts;

final readonly class CollectionPage
{
    public function __construct(public array $records, public ?string $nextCursor, public array $rateLimit, public string $availability, public array $limitations = []) {}
}
