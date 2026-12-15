<?php

namespace App\Channels;

use Carbon\CarbonImmutable;

/** Mẫu chung của một lượt kênh gửi đơn sang. */
final readonly class OrderEvent
{
    /** @param list<array{sku: string, qty: int, price: int}> $items */
    public function __construct(
        public string $channel,
        public string $externalId,
        public EventType $type,
        public string $warehouse,
        public CarbonImmutable $occurredAt,
        public array $items,
        public array $raw,
    ) {}
}
