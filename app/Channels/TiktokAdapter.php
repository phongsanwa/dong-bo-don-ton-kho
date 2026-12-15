<?php

namespace App\Channels;

class TiktokAdapter extends ChannelAdapter
{
    public function channel(): string
    {
        return 'tiktok';
    }

    protected function rawId(array $raw): mixed
    {
        return $raw['data']['order_id'] ?? null;
    }

    public function toEvent(array $raw): OrderEvent
    {
        $order = $raw['data'] ?? [];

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
            occurredAt: $this->parseTime('Y-m-d\TH:i:sP', $order['update_time'] ?? null),
            items: $order['line_items'] ?? null,
            // TikTok gửi giá dạng chuỗi.
            itemKeys: ['seller_sku', 'quantity', 'sale_price'],
        );
    }
}
