<?php

namespace App\Channels;

use Carbon\CarbonImmutable;

class ShopeeAdapter extends ChannelAdapter
{
    public function channel(): string
    {
        return 'shopee';
    }

    protected function rawId(array $raw): mixed
    {
        return $raw['order_sn'] ?? null;
    }

    public function toEvent(array $raw): OrderEvent
    {
        return $this->build(
            raw: $raw,
            status: $raw['order_status'] ?? null,
            statuses: [
                'READY_TO_SHIP' => EventType::New,
                'CANCELLED' => EventType::Cancelled,
                'TO_RETURN' => EventType::Returned,
            ],
            warehouse: $raw['warehouse_code'] ?? null,
            warehouses: ['WH_HN' => 'HN', 'WH_HCM' => 'HCM'],
            occurredAt: is_int($raw['update_time'] ?? null)
                ? CarbonImmutable::createFromTimestamp($raw['update_time'])
                : null,
            items: $raw['item_list'] ?? null,
            itemKeys: ['model_sku', 'model_quantity_purchased', 'model_discounted_price'],
        );
    }
}
