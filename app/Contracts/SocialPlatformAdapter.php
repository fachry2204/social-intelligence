<?php

namespace App\Contracts;

/** Official API adapters implement this in Phase 3. Unsupported searches must be explicit. */
interface SocialPlatformAdapter
{
    public function capabilities(): array;

    public function collect(array $query, string $accessToken, ?string $cursor = null): CollectionPage;

    public function revoke(string $accessToken): void;
}
