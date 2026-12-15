<?php

namespace App\Channels;

use Carbon\CarbonImmutable;

class TiktokAdapter extends ChannelAdapter
{
    public function channel(): string
    {
        return 'tiktok';
    }

    public function externalId(array $raw): ?string
    {
        return $raw['data']['order_id'] ?? null;
    }

    public function toEvent(array $raw): OrderEvent
    {
        $order = $raw['data'] ?? [];
        $time = $order['update_time'] ?? null;

        return $this->build(
            raw: $raw,
            status: $order['status'] ?? null,
            statuses: [
                'AWAITING_SHIPMENT' => EventType::New,
                'CANCELLED' => EventType::Cancelled,
                'RETURN_COMPLETED' => EventType::Returned,
            ],
            warehouse: $order['fulfillment']['warehouse']['name'] ?? null,
            warehouses: ['Kho Hà Nội' => 'HN', 'Kho Hồ Chí Minh' => 'HCM'],
            // "P" bắt buộc có múi giờ, ví dụ +07:00.
            occurredAt: is_string($time) && CarbonImmutable::hasFormat($time, 'Y-m-d\TH:i:sP')
                ? CarbonImmutable::createFromFormat('Y-m-d\TH:i:sP', $time)
                : null,
            items: array_map(fn ($item) => [
                $item['seller_sku'] ?? null,
                $item['quantity'] ?? null,
                $item['sale_price'] ?? null, // TikTok gửi giá dạng chuỗi
            ], $order['line_items'] ?? []),
        );
    }
}
