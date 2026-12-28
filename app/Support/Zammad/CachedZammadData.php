<?php

namespace App\Support\Zammad;

use Carbon\CarbonImmutable;

final readonly class CachedZammadData
{
    /**
     * @param  array<int|string, mixed>  $data
     */
    public function __construct(
        public array $data,
        public ?CarbonImmutable $fetchedAt,
        public bool $isStale,
        public bool $isAvailable,
    ) {}

    /** @param array<int|string, mixed> $empty */
    public static function unavailable(array $empty): self
    {
        return new self($empty, null, false, false);
    }
}
