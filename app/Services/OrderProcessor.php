<?php

namespace App\Services;

use App\Channels\EventType;
use App\Channels\OrderEvent;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Áp dụng các quy tắc nghiệp vụ trong DOC_TRUOC.md cho từng lượt gửi đơn. */
class OrderProcessor
{
    public const ACCEPTED = 'accepted';      // đơn mới, đã trừ tồn

    public const REJECTED = 'rejected';      // thiếu tồn, không trừ phần nào

    public const DUPLICATE = 'duplicate';    // đơn mới gửi lại, bỏ qua

    public const RESTOCKED = 'restocked';    // huỷ/hoàn, đã cộng lại tồn

    public const IGNORED = 'ignored';        // đơn huỷ/hoàn, không có gì để trừ hay cộng

    public const INVALID = 'invalid';        // dữ liệu không đọc được

    /** Toàn bộ một lượt gửi (tồn, đơn, sổ, nhật ký) nằm trong một transaction. */
    public function process(OrderEvent $event): string
    {
        return DB::transaction(function () use ($event) {
            // Hai tiến trình cùng nhận một đơn thì phải xử lý lần lượt, kể cả khi đơn chưa có dòng nào để khoá.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["{$event->channel}:{$event->externalId}"]);

            $order = Order::where('channel', $event->channel)->where('external_id', $event->externalId)->first();

            [$result, $reason] = $event->type === EventType::New
                ? $this->handleNew($event, $order)
                : $this->handleClose($event, $order);

            $this->log($event->channel, $event->externalId, $result, $reason, $event->raw, $event);

            return $result;
        });
    }

    public function logInvalid(string $channel, ?string $externalId, string $reason, mixed $raw): void
    {
        $this->log($channel, $externalId, self::INVALID, $reason, $raw);
    }

    /** @return array{0: string, 1: ?string} */
    private function handleNew(OrderEvent $event, ?Order $order): array
    {
        if ($order) {
            return [self::DUPLICATE, 'Đơn đã được xử lý trước đó, không trừ tồn lần nữa'];
        }

        // Gộp theo mã, phòng khi một mã nằm ở nhiều dòng của cùng một đơn.
        $needs = [];
        foreach ($event->items as $item) {
            $needs[$item['sku']] = ($needs[$item['sku']] ?? 0) + $item['qty'];
        }

        // Khoá theo thứ tự mã cố định để hai đơn không khoá chéo nhau.
        $stock = DB::table('inventory')
            ->where('warehouse', $event->warehouse)
            ->whereIn('sku', array_keys($needs))
            ->orderBy('sku')
            ->lockForUpdate()
            ->pluck('qty', 'sku');

        $unknown = array_diff(array_keys($needs), $stock->keys()->all());
        if ($unknown) {
            throw new InvalidArgumentException("mã không có ở kho {$event->warehouse}: ".implode(', ', $unknown));
        }

        // Lượt huỷ/hoàn có thể tới trước lượt tạo: lưu đơn là đã huỷ/hoàn, không trừ tồn.
        $closed = DB::table('import_log')
            ->where(['channel' => $event->channel, 'external_id' => $event->externalId, 'result' => self::IGNORED])
            ->whereIn('event_type', [EventType::Cancelled->value, EventType::Returned->value])
            ->orderBy('id')
            ->first(['event_type', 'occurred_at']);

        $shortages = [];
        foreach ($closed ? [] : $needs as $sku => $qty) {
            if ($stock[$sku] < $qty) {
                $shortages[] = ['sku' => $sku, 'need' => $qty, 'available' => $stock[$sku]];
            }
        }

        $order = Order::create([
            'channel' => $event->channel,
            'external_id' => $event->externalId,
            'warehouse' => $event->warehouse,
            'status' => $closed->event_type ?? ($shortages ? 'rejected' : 'accepted'),
            'ordered_at' => $event->occurredAt,
            'closed_at' => $closed?->occurred_at,
            'total' => array_sum(array_map(fn ($item) => $item['qty'] * $item['price'], $event->items)),
            'shortages' => $shortages ?: null,
        ]);
        $order->items()->createMany($event->items);

        if ($closed) {
            $label = mb_strtolower(Order::STATUSES[$order->status]);

            return [self::IGNORED, "Đơn {$label} trước khi lượt tạo tới, không trừ tồn"];
        }

        if ($shortages) {
            return [self::REJECTED, 'Không đủ tồn: '.implode('; ', array_map(
                fn ($s) => "{$s['sku']} cần {$s['need']}, còn {$s['available']}", $shortages,
            ))];
        }

        $this->moveStock($order, $needs, -1, 'order');

        return [self::ACCEPTED, null];
    }

    /** @return array{0: string, 1: ?string} */
    private function handleClose(OrderEvent $event, ?Order $order): array
    {
        if (! $order) {
            return [self::IGNORED, 'Huỷ/hoàn một đơn chưa từng nhận'];
        }

        if ($order->status !== 'accepted') {
            $label = mb_strtolower(Order::STATUSES[$order->status]);

            return [self::IGNORED, "Đơn {$label} từ trước, không cộng lại tồn"];
        }

        // Cộng theo đúng những gì đã trừ, không theo nội dung của lượt huỷ/hoàn.
        $taken = $order->items()->selectRaw('sku, SUM(qty) AS qty')->groupBy('sku')->pluck('qty', 'sku')->all();
        $this->moveStock($order, $taken, 1, $event->type->value);

        $order->update(['status' => $event->type->value, 'closed_at' => $event->occurredAt]);

        return [self::RESTOCKED, null];
    }

    /** @param array<string, int> $quantities */
    private function moveStock(Order $order, array $quantities, int $sign, string $reason): void
    {
        ksort($quantities);

        foreach ($quantities as $sku => $qty) {
            DB::table('inventory')
                ->where('warehouse', $order->warehouse)
                ->where('sku', $sku)
                ->increment('qty', $sign * $qty);

            DB::table('stock_movements')->insert([
                'sku' => $sku,
                'warehouse' => $order->warehouse,
                'delta' => $sign * $qty,
                'reason' => $reason,
                'order_id' => $order->id,
            ]);
        }
    }

    private function log(string $channel, ?string $externalId, string $result, ?string $reason, mixed $raw, ?OrderEvent $event = null): void
    {
        DB::table('import_log')->insert([
            'channel' => $channel,
            'external_id' => $externalId,
            'result' => $result,
            'reason' => $reason,
            'raw' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'event_type' => $event?->type->value,
            'occurred_at' => $event?->occurredAt,
        ]);
    }
}
