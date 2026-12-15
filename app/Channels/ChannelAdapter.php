<?php

namespace App\Channels;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Đưa dữ liệu riêng của một kênh về OrderEvent.
 * Gặp giá trị lạ thì báo lỗi, không tự đoán.
 */
abstract class ChannelAdapter
{
    protected const TIMEZONE = 'Asia/Ho_Chi_Minh';

    abstract public function channel(): string;

    abstract public function externalId(array $raw): ?string;

    abstract public function toEvent(array $raw): OrderEvent;

    /**
     * @param  array<string, EventType>  $statuses
     * @param  array<string, string>  $warehouses
     * @param  iterable<array{0: mixed, 1: mixed, 2: mixed}>  $items  mã, số lượng, giá
     */
    protected function build(
        array $raw,
        mixed $status,
        array $statuses,
        mixed $warehouse,
        array $warehouses,
        ?CarbonImmutable $occurredAt,
        iterable $items,
    ): OrderEvent {
        $lines = [];

        foreach ($items as [$sku, $qty, $price]) {
            $lines[] = [
                'sku' => is_string($sku) && $sku !== '' ? $sku : $this->fail('thiếu mã sản phẩm'),
                'qty' => $this->integer($qty, 1, 'số lượng'),
                'price' => $this->integer($price, 0, 'giá'),
            ];
        }

        return new OrderEvent(
            channel: $this->channel(),
            externalId: $this->externalId($raw) ?? $this->fail('thiếu mã đơn'),
            type: $statuses[$status ?? ''] ?? $this->fail('trạng thái lạ: '.json_encode($status)),
            warehouse: $warehouses[$warehouse ?? ''] ?? $this->fail('kho lạ: '.json_encode($warehouse, JSON_UNESCAPED_UNICODE)),
            occurredAt: $occurredAt?->setTimezone(self::TIMEZONE) ?? $this->fail('thiếu hoặc sai thời gian'),
            items: $lines ?: $this->fail('đơn không có sản phẩm'),
            raw: $raw,
        );
    }

    private function integer(mixed $value, int $min, string $label): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);

        return $number !== false ? $number : $this->fail("{$label} không hợp lệ: ".json_encode($value));
    }

    private function fail(string $message): never
    {
        throw new InvalidArgumentException($message);
    }
}
