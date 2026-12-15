<?php

namespace App\Channels;

class WebsiteAdapter extends ChannelAdapter
{
    public function channel(): string
    {
        return 'web';
    }

    protected function rawId(array $raw): mixed
    {
        return $raw['ma_don'] ?? null;
    }

    public function toEvent(array $raw): OrderEvent
    {
        return $this->build(
            raw: $raw,
            status: $raw['trang_thai'] ?? null,
            statuses: [
                'moi' => EventType::New,
                'huy' => EventType::Cancelled,
                'hoan' => EventType::Returned,
            ],
            warehouse: $raw['kho_xuat'] ?? null,
            warehouses: ['HN' => 'HN', 'HCM' => 'HCM'],
            // Ngày/tháng/năm, không ghi múi giờ: hiểu là giờ Việt Nam.
            occurredAt: $this->parseTime('d/m/Y H:i', $raw['thoi_gian'] ?? null),
            items: $raw['san_pham'] ?? null,
            itemKeys: ['ma', 'sl', 'don_gia'],
        );
    }
}
