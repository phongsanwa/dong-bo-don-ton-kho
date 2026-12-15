<?php

namespace App\Channels;

use Carbon\CarbonImmutable;

class WebsiteAdapter extends ChannelAdapter
{
    public function channel(): string
    {
        return 'web';
    }

    public function externalId(array $raw): ?string
    {
        return $raw['ma_don'] ?? null;
    }

    public function toEvent(array $raw): OrderEvent
    {
        $time = $raw['thoi_gian'] ?? null;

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
            occurredAt: is_string($time) && CarbonImmutable::hasFormat($time, 'd/m/Y H:i')
                ? CarbonImmutable::createFromFormat('!d/m/Y H:i', $time, self::TIMEZONE)
                : null,
            items: array_map(fn ($item) => [
                $item['ma'] ?? null,
                $item['sl'] ?? null,
                $item['don_gia'] ?? null,
            ], $raw['san_pham'] ?? []),
        );
    }
}
