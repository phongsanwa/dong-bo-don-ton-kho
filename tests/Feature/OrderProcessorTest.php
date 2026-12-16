<?php

namespace Tests\Feature;

use App\Channels\EventType;
use App\Channels\OrderEvent;
use App\Models\Order;
use App\Services\OrderProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('products')->insert([
            ['sku' => 'A', 'name' => 'Sản phẩm A', 'price' => 100],
            ['sku' => 'B', 'name' => 'Sản phẩm B', 'price' => 200],
        ]);
        DB::table('inventory')->insert([
            ['sku' => 'A', 'warehouse' => 'HN', 'qty' => 10, 'min_qty' => 5],
            ['sku' => 'A', 'warehouse' => 'HCM', 'qty' => 10, 'min_qty' => 5],
            ['sku' => 'B', 'warehouse' => 'HN', 'qty' => 1, 'min_qty' => 0],
        ]);
    }

    /** @param array<string, int> $items */
    private function send(EventType $type, array $items, string $id = 'D1', string $channel = 'web'): string
    {
        $lines = [];
        foreach ($items as $sku => $qty) {
            $lines[] = ['sku' => $sku, 'qty' => $qty, 'price' => 100];
        }

        return $this->sendLines($type, $lines, $id, $channel);
    }

    private function sendLines(EventType $type, array $lines, string $id = 'D1', string $channel = 'web'): string
    {
        return app(OrderProcessor::class)->process(new OrderEvent(
            $channel, $id, $type, 'HN', CarbonImmutable::parse('2026-12-01 09:00'), $lines, ['id' => $id],
        ));
    }

    private function qty(string $sku, string $warehouse = 'HN'): int
    {
        return DB::table('inventory')->where(['sku' => $sku, 'warehouse' => $warehouse])->value('qty');
    }

    public function test_new_order_takes_stock_from_its_own_warehouse_only(): void
    {
        $this->assertSame('accepted', $this->send(EventType::New, ['A' => 3]));
        $this->assertSame(7, $this->qty('A'));
        $this->assertSame(10, $this->qty('A', 'HCM'));
    }

    public function test_duplicate_order_takes_stock_once(): void
    {
        $this->send(EventType::New, ['A' => 3]);

        $this->assertSame('duplicate', $this->send(EventType::New, ['A' => 3]));
        $this->assertSame(7, $this->qty('A'));
        $this->assertSame(1, Order::count());
    }

    public function test_same_code_on_another_channel_is_another_order(): void
    {
        $this->send(EventType::New, ['A' => 3], channel: 'web');

        $this->assertSame('accepted', $this->send(EventType::New, ['A' => 3], channel: 'shopee'));
        $this->assertSame(4, $this->qty('A'));
    }

    public function test_order_is_rejected_whole_when_one_line_is_short(): void
    {
        $this->assertSame('rejected', $this->send(EventType::New, ['A' => 3, 'B' => 2]));

        $this->assertSame(10, $this->qty('A'));
        $this->assertSame(1, $this->qty('B'));
        $this->assertSame([['need' => 2, 'sku' => 'B', 'available' => 1]], array_map(
            fn ($s) => ['need' => $s['need'], 'sku' => $s['sku'], 'available' => $s['available']],
            Order::first()->shortages,
        ));
        $this->assertDatabaseHas('import_log', ['result' => 'rejected', 'reason' => 'Không đủ tồn: B cần 2, còn 1']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_rejected_order_stays_rejected_when_sent_again(): void
    {
        $this->send(EventType::New, ['B' => 2]);
        DB::table('inventory')->where('sku', 'B')->update(['qty' => 50]);

        $this->assertSame('duplicate', $this->send(EventType::New, ['B' => 2]));
        $this->assertSame(50, $this->qty('B'));
    }

    public function test_order_can_take_the_last_unit(): void
    {
        $this->assertSame('accepted', $this->send(EventType::New, ['B' => 1]));
        $this->assertSame(0, $this->qty('B'));
    }

    public function test_same_sku_on_two_lines_is_checked_as_a_total(): void
    {
        $line = ['sku' => 'A', 'qty' => 6, 'price' => 100];

        $this->assertSame('rejected', $this->sendLines(EventType::New, [$line, $line]));
        $this->assertSame(10, $this->qty('A'));
    }

    public function test_cancel_and_return_restock_exactly_once(): void
    {
        foreach ([EventType::Cancelled, EventType::Returned] as $type) {
            $this->send(EventType::New, ['A' => 3], $type->value);

            $this->assertSame('restocked', $this->send($type, ['A' => 3], $type->value));
            $this->assertSame('ignored', $this->send($type, ['A' => 3], $type->value));
            $this->assertSame(10, $this->qty('A'));
            $this->assertDatabaseHas('orders', ['external_id' => $type->value, 'status' => $type->value]);
        }
    }

    public function test_return_after_cancel_does_not_restock_again(): void
    {
        $this->send(EventType::New, ['A' => 3]);
        $this->send(EventType::Cancelled, ['A' => 3]);

        $this->assertSame('ignored', $this->send(EventType::Returned, ['A' => 3]));
        $this->assertSame(10, $this->qty('A'));
    }

    public function test_cancelling_a_rejected_order_does_not_restock(): void
    {
        $this->send(EventType::New, ['B' => 2]);

        $this->assertSame('ignored', $this->send(EventType::Cancelled, ['B' => 2]));
        $this->assertSame(1, $this->qty('B'));
        $this->assertDatabaseHas('orders', ['status' => 'rejected']);
    }

    public function test_cancelling_an_unknown_order_does_not_restock(): void
    {
        $this->assertSame('ignored', $this->send(EventType::Cancelled, ['A' => 3]));
        $this->assertSame(10, $this->qty('A'));
        $this->assertSame(0, Order::count());
    }

    public function test_events_after_an_early_cancel_never_move_stock(): void
    {
        $this->send(EventType::Cancelled, ['B' => 2]);
        $this->send(EventType::Returned, ['B' => 2]);

        // Đặt nhiều hơn tồn: vẫn là đơn đã huỷ (lượt đóng đầu tiên), không phải đơn bị từ chối.
        $this->assertSame('ignored', $this->send(EventType::New, ['B' => 2]));
        $this->assertSame('duplicate', $this->send(EventType::New, ['B' => 2]));
        $this->assertSame('ignored', $this->send(EventType::Cancelled, ['B' => 2]));

        $this->assertSame('cancelled', Order::sole()->status);
        $this->assertNull(Order::sole()->shortages);
        $this->assertSame(1, $this->qty('B'));
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_early_cancel_only_affects_the_same_channel(): void
    {
        $this->send(EventType::Cancelled, ['A' => 3], channel: 'shopee');

        $this->assertSame('accepted', $this->send(EventType::New, ['A' => 3], channel: 'web'));
        $this->assertSame(7, $this->qty('A'));
    }

    public function test_unknown_sku_changes_nothing(): void
    {
        try {
            $this->send(EventType::New, ['A' => 1, 'LA' => 1]);
            $this->fail('Phải báo lỗi với mã lạ');
        } catch (InvalidArgumentException) {
            $this->assertSame(10, $this->qty('A'));
            $this->assertSame(0, Order::count());
        }
    }

    public function test_database_refuses_negative_stock(): void
    {
        $this->expectException(QueryException::class);

        DB::table('inventory')->where('sku', 'B')->update(['qty' => -1]);
    }

    public function test_alert_appears_below_minimum_per_warehouse(): void
    {
        $this->send(EventType::New, ['A' => 5]);
        $this->assertDatabaseCount('low_stock', 0); // còn 5, đúng bằng mức tối thiểu

        $this->send(EventType::New, ['A' => 1], 'D2');
        $this->assertSame([['A', 'HN', 4]], DB::table('low_stock')->get()->map(fn ($r) => [$r->sku, $r->warehouse, $r->qty])->all());
    }

    public function test_order_total_and_lines_are_saved(): void
    {
        $this->sendLines(EventType::New, [
            ['sku' => 'A', 'qty' => 2, 'price' => 150],
            ['sku' => 'B', 'qty' => 1, 'price' => 200],
        ]);

        $order = Order::with('items')->first();
        $this->assertSame(500, $order->total);
        $this->assertSame(['A' => 2, 'B' => 1], $order->items->pluck('qty', 'sku')->all());
        $this->assertSame('2026-12-01 09:00', $order->ordered_at->format('Y-m-d H:i'));
    }

    public function test_every_short_sku_is_listed(): void
    {
        $this->send(EventType::New, ['A' => 11, 'B' => 2]);

        $this->assertSame(['A', 'B'], array_column(Order::first()->shortages, 'sku'));
    }

    public function test_new_order_sent_again_after_cancel_does_not_take_stock(): void
    {
        $this->send(EventType::New, ['A' => 3]);
        $this->send(EventType::Cancelled, ['A' => 3]);

        $this->assertSame('duplicate', $this->send(EventType::New, ['A' => 3]));
        $this->assertSame(10, $this->qty('A'));
    }

    public function test_returning_a_rejected_order_does_not_restock(): void
    {
        $this->send(EventType::New, ['B' => 2]);

        $this->assertSame('ignored', $this->send(EventType::Returned, ['B' => 2]));
        $this->assertSame(1, $this->qty('B'));
    }

    public function test_restock_uses_what_was_taken_not_what_the_cancel_says(): void
    {
        $this->send(EventType::New, ['A' => 3]);
        $this->send(EventType::Cancelled, ['A' => 9, 'B' => 5]);

        $this->assertSame(10, $this->qty('A'));
        $this->assertSame(1, $this->qty('B'));
    }

    public function test_stock_freed_by_a_cancel_can_be_sold_again(): void
    {
        $this->send(EventType::New, ['B' => 1], 'D1');
        $this->assertSame('rejected', $this->send(EventType::New, ['B' => 1], 'D2'));
        $this->send(EventType::Cancelled, ['B' => 1], 'D1');

        $this->assertSame('accepted', $this->send(EventType::New, ['B' => 1], 'D3'));
        $this->assertSame(0, $this->qty('B'));
    }

    public function test_every_delivery_is_logged(): void
    {
        $this->send(EventType::New, ['A' => 1]);
        $this->send(EventType::New, ['A' => 1]);
        $this->send(EventType::Cancelled, ['A' => 1]);
        $this->send(EventType::Cancelled, ['A' => 1]);

        $this->assertSame(
            ['accepted', 'duplicate', 'restocked', 'ignored'],
            DB::table('import_log')->orderBy('id')->pluck('result')->all(),
        );
    }

    public function test_ledger_records_each_change(): void
    {
        $this->send(EventType::New, ['A' => 3]);
        $this->send(EventType::Returned, ['A' => 3]);

        $this->assertSame(
            [['order', -3], ['returned', 3]],
            DB::table('stock_movements')->orderBy('id')->get()->map(fn ($m) => [$m->reason, $m->delta])->all(),
        );
    }

    public function test_failure_midway_rolls_everything_back(): void
    {
        DB::statement('ALTER TABLE import_log ADD CONSTRAINT tam_thoi CHECK (false)');

        try {
            $this->send(EventType::New, ['A' => 3]);
            $this->fail('Ghi nhật ký phải lỗi');
        } catch (QueryException) {
            $this->assertSame(10, $this->qty('A'));
            $this->assertSame(0, Order::count());
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    public function test_database_refuses_two_orders_with_the_same_code(): void
    {
        $this->send(EventType::New, ['A' => 1]);
        $this->expectException(QueryException::class);

        Order::first()->replicate()->save();
    }

    public function test_alert_disappears_after_restock(): void
    {
        $this->send(EventType::New, ['A' => 6]);
        $this->assertDatabaseCount('low_stock', 1);

        $this->send(EventType::Cancelled, ['A' => 6]);
        $this->assertDatabaseCount('low_stock', 0);
    }

    /** AC-01: tồn của từng dòng trong đơn đều giảm đúng số lượng. */
    public function test_every_line_of_an_accepted_order_takes_its_own_quantity(): void
    {
        $this->send(EventType::New, ['A' => 3, 'B' => 1]);

        $this->assertSame(7, $this->qty('A')); // 10 - 3
        $this->assertSame(0, $this->qty('B')); // 1 - 1
        $this->assertSame('accepted', Order::sole()->status);
    }

    /** AC-04, AS-06: lượt huỷ/hoàn ghi kho HCM, nhưng đơn đã trừ ở HN nên phải cộng lại vào HN. */
    public function test_restock_goes_to_the_warehouse_the_stock_was_taken_from(): void
    {
        foreach ([EventType::Cancelled, EventType::Returned] as $type) {
            $this->send(EventType::New, ['A' => 3], $type->value);
            $this->assertSame(7, $this->qty('A'));

            app(OrderProcessor::class)->process(new OrderEvent(
                'web', $type->value, $type, 'HCM', CarbonImmutable::parse('2026-12-02 09:00'), [['sku' => 'A', 'qty' => 3, 'price' => 100]], [],
            ));

            $this->assertSame(10, $this->qty('A'));
            $this->assertSame(10, $this->qty('A', 'HCM'));
            $this->assertDatabaseHas('orders', ['external_id' => $type->value, 'status' => $type->value]);
        }
    }

    /** @return iterable<string, array{0: list<EventType>, 1: EventType, 2: string, 3: ?string}> các lượt trước, lượt đang xét, ghi nhận, trạng thái đơn */
    public static function transitionsThatKeepTheState(): iterable
    {
        [$new, $cancel, $return] = [EventType::New, EventType::Cancelled, EventType::Returned];

        yield 'dòng 6: bị từ chối, tạo' => [[$new], $new, 'duplicate', 'rejected'];
        yield 'dòng 7: bị từ chối, huỷ' => [[$new], $cancel, 'ignored', 'rejected'];
        yield 'dòng 7: bị từ chối, hoàn' => [[$new], $return, 'ignored', 'rejected'];
        yield 'dòng 8: đã cộng lại vì huỷ, tạo' => [[$new, $cancel], $new, 'duplicate', 'cancelled'];
        yield 'dòng 8: đã cộng lại vì hoàn, tạo' => [[$new, $return], $new, 'duplicate', 'returned'];
        yield 'dòng 9: đã cộng lại vì hoàn, huỷ' => [[$new, $return], $cancel, 'ignored', 'returned'];
        yield 'dòng 12: huỷ trước khi tạo, hoàn khi chưa có lượt tạo' => [[$cancel], $return, 'ignored', null];
        yield 'dòng 12: huỷ trước khi tạo, hoàn sau lượt tạo' => [[$cancel, $new], $return, 'ignored', 'cancelled'];
    }

    /** Bảng chuyển trạng thái: giữ nguyên trạng thái, tồn không đổi, ghi nhật ký có lý do. */
    #[DataProvider('transitionsThatKeepTheState')]
    public function test_event_that_keeps_the_state_is_logged_with_a_reason(array $before, EventType $event, string $result, ?string $status): void
    {
        // Đơn bị từ chối cần B × 2 trong khi chỉ còn 1; các trường hợp khác mua A × 3.
        $items = $status === 'rejected' ? ['B' => 2] : ['A' => 3];
        foreach ($before as $type) {
            $this->send($type, $items);
        }

        $this->send($event, $items);

        $log = DB::table('import_log')->orderByDesc('id')->first();
        $this->assertSame($result, $log->result);
        $this->assertNotEmpty($log->reason);
        $this->assertSame($status, Order::first()?->status);
        $this->assertSame([10, 10, 1], [$this->qty('A'), $this->qty('A', 'HCM'), $this->qty('B')]);
    }
}
