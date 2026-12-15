<?php

namespace App\Channels;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Đưa dữ liệu riêng của một kênh về OrderEvent.
 * Gặp giá trị lạ hoặc sai kiểu thì báo InvalidArgumentException, không tự đoán.
 */
abstract class ChannelAdapter
{
    protected const TIMEZONE = 'Asia/Ho_Chi_Minh';

    abstract public function channel(): string;

    abstract public function toEvent(array $raw): OrderEvent;

    /** Giá trị mã đơn đúng như kênh gửi, chưa kiểm tra. */
    abstract protected function rawId(array $raw): mixed;

    public function externalId(array $raw): ?string
    {
        $id = $this->rawId($raw);

        return is_int($id) || (is_string($id) && $id !== '') ? (string) $id : null;
    }

    /**
     * @param  array<string, EventType>  $statuses
     * @param  array<string, string>  $warehouses
     * @param  array{0: string, 1: string, 2: string}  $itemKeys  tên trường mã, số lượng, giá
     */
    protected function build(
        array $raw,
        mixed $status,
        array $statuses,
        mixed $warehouse,
        array $warehouses,
        ?CarbonImmutable $occurredAt,
        mixed $items,
        array $itemKeys,
    ): OrderEvent {
        if (! is_array($items) || $items === []) {
            $this->fail('đơn không có sản phẩm');
        }

        [$skuKey, $qtyKey, $priceKey] = $itemKeys;
        $lines = [];

        foreach ($items as $item) {
            $sku = $item[$skuKey] ?? null;

            $lines[] = [
                'sku' => is_string($sku) && $sku !== '' ? $sku : $this->fail('thiếu mã sản phẩm'),
                'qty' => $this->integer($item[$qtyKey] ?? null, 1, 'số lượng'),
                'price' => $this->integer($item[$priceKey] ?? null, 0, 'giá'),
            ];
        }

        return new OrderEvent(
            channel: $this->channel(),
            externalId: $this->externalId($raw) ?? $this->fail('thiếu mã đơn'),
            type: $this->lookup($statuses, $status, 'trạng thái'),
            warehouse: $this->lookup($warehouses, $warehouse, 'kho'),
            occurredAt: $occurredAt?->setTimezone(self::TIMEZONE) ?? $this->fail('thiếu hoặc sai thời gian'),
            items: $lines,
            raw: $raw,
        );
    }

    /** Trả về null nếu sai định dạng hoặc ngày giờ không tồn tại, ví dụ 31/02. */
    protected function parseTime(string $format, mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat("!{$format}", $value, new DateTimeZone(self::TIMEZONE));

        // PHP tự đẩy 31/02 thành 03/03 và chỉ để lại cảnh báo ở đây.
        return $time && DateTimeImmutable::getLastErrors() === false ? CarbonImmutable::instance($time) : null;
    }

    private function lookup(array $map, mixed $value, string $label): mixed
    {
        return is_string($value) && isset($map[$value])
            ? $map[$value]
            : $this->fail("{$label} lạ: ".json_encode($value, JSON_UNESCAPED_UNICODE));
    }

    private function integer(mixed $value, int $min, string $label): int
    {
        $number = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);

        return $number !== false ? $number : $this->fail("{$label} không hợp lệ: ".json_encode($value));
    }

    private function fail(string $message): never
    {
        throw new InvalidArgumentException($message);
    }
}
