<?php

namespace Tests\Feature;

use App\Channels\OrderEvent;
use App\Channels\ShopeeAdapter;
use App\Channels\TiktokAdapter;
use App\Channels\WebsiteAdapter;
use App\Models\Order;
use App\Services\OrderProcessor;
use Database\Seeders\InitialStockSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * So toàn bộ dữ liệu mẫu với tests/expected.json. File đó được tính bằng một chương trình riêng,
 * không lấy từ kết quả của dự án này. Test đỏ thì xem lại code, không sửa expected.json.
 */
class GoldenTest extends TestCase
{
    use RefreshDatabase;

    private const ADAPTERS = [
        'shopee' => ShopeeAdapter::class,
        'tiktok' => TiktokAdapter::class,
        'web' => WebsiteAdapter::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InitialStockSeeder::class);
    }

    private static function expected(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../expected.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Kết quả cuối cùng, đọc từ database và viết theo cấu trúc của expected.json. */
    private function finalState(): array
    {
        $stock = $revenue = [];
        foreach (DB::table('inventory')->orderBy('sku')->orderBy('warehouse')->get() as $row) {
            $stock[$row->sku][$row->warehouse] = $row->qty;
        }
        foreach (DB::table('revenue_daily')->orderBy('day')->orderBy('channel')->get() as $row) {
            $revenue[$row->day][$row->channel] = $row->revenue;
        }

        return [
            'stock' => $stock,
            'rejected' => Order::where('status', 'rejected')->orderBy('channel')->orderByRaw('external_id COLLATE "C"')->get()
                ->map(fn (Order $order) => [
                    'channel' => $order->channel,
                    'order' => $order->external_id,
                    'warehouse' => $order->warehouse,
                    'at' => $order->ordered_at->toIso8601String(),
                    'short' => collect($order->shortages)->sortBy('sku')
                        ->mapWithKeys(fn ($s) => [$s['sku'] => [$s['need'], $s['available']]])->all(),
                ])->all(),
            'alerts' => DB::table('low_stock')->orderBy('sku')->orderBy('warehouse')->get()
                ->map(fn ($r) => ['sku' => $r->sku, 'warehouse' => $r->warehouse, 'qty' => $r->qty, 'min_qty' => $r->min_qty])->all(),
            'revenue' => $revenue,
        ];
    }

    private function assertResultIsExpected(): void
    {
        $expected = self::expected();

        foreach ($this->finalState() as $part => $actual) {
            $this->assertSame($expected[$part], $actual, $part);
        }
    }

    /**
     * @param  list<string>  $channels  thứ tự đọc 3 file
     * @return list<OrderEvent>
     */
    private function events(array $channels): array
    {
        $events = [];
        foreach ($channels as $channel) {
            foreach (json_decode(file_get_contents(database_path("data/don_{$channel}.json")), true) as $raw) {
                $events[] = app(self::ADAPTERS[$channel])->toEvent($raw);
            }
        }
        usort($events, fn ($a, $b) => $a->occurredAt <=> $b->occurredAt);

        return $events;
    }

    public function test_expected_file_has_the_agreed_size(): void
    {
        $expected = self::expected();

        $this->assertSame(250, $expected['events']['total']);
        $this->assertCount(40, array_merge(...array_map('array_values', array_values($expected['stock']))));
        $this->assertCount(23, $expected['rejected']);
        $this->assertCount(12, $expected['duplicates']);
        $this->assertCount(4, $expected['alerts']);
    }

    public function test_sample_data_gives_the_expected_result(): void
    {
        $this->artisan('orders:import')->assertSuccessful();
        $expected = self::expected();

        $this->assertResultIsExpected();

        $counts = DB::table('import_log')->selectRaw('result, COUNT(*) AS n')->groupBy('result')->orderBy('result')->pluck('n', 'result')->all();
        $this->assertSame($expected['events'], ['total' => array_sum($counts)] + $counts);

        $this->assertSame($expected['duplicates'], DB::table('import_log')->where('result', 'duplicate')
            ->orderBy('channel')->orderByRaw('external_id COLLATE "C"')->get()
            ->map(fn ($r) => ['channel' => $r->channel, 'order' => $r->external_id])->all());
    }

    public function test_importing_twice_changes_nothing(): void
    {
        $this->artisan('orders:import')->assertSuccessful();
        $movements = DB::table('stock_movements')->count();

        $this->artisan('orders:import')->assertSuccessful();

        $this->assertResultIsExpected();
        $this->assertSame($movements, DB::table('stock_movements')->count());
        $this->assertSame(210, Order::count());
    }

    /** @return iterable<string, array{list<string>}> */
    public static function fileOrders(): iterable
    {
        foreach ([
            ['shopee', 'tiktok', 'web'], ['shopee', 'web', 'tiktok'], ['tiktok', 'shopee', 'web'],
            ['tiktok', 'web', 'shopee'], ['web', 'shopee', 'tiktok'], ['web', 'tiktok', 'shopee'],
        ] as $order) {
            yield implode(', ', $order) => [$order];
        }
    }

    /**
     * Thứ tự đọc file nằm cố định trong lệnh orders:import, nên test này tự gộp và sắp xếp như lệnh đó.
     *
     * @param  list<string>  $channels
     */
    #[DataProvider('fileOrders')]
    public function test_order_of_the_three_files_does_not_matter(array $channels): void
    {
        foreach ($this->events($channels) as $event) {
            app(OrderProcessor::class)->process($event);
        }

        $this->assertResultIsExpected();
    }

    public function test_order_of_entries_inside_the_files_does_not_matter(): void
    {
        $dir = storage_path('framework/testing/golden-'.uniqid());
        File::makeDirectory($dir, recursive: true);

        try {
            foreach (array_keys(self::ADAPTERS) as $channel) {
                $rows = json_decode(file_get_contents(database_path("data/don_{$channel}.json")), true);
                file_put_contents("{$dir}/don_{$channel}.json", json_encode(array_reverse($rows)));
            }
            $this->artisan('orders:import', ['dir' => $dir])->assertSuccessful();
        } finally {
            File::deleteDirectory($dir);
        }

        $this->assertResultIsExpected();
    }

    public function test_stock_matches_the_ledger_after_every_event(): void
    {
        $opening = DB::table('inventory')->selectRaw("sku || ' ' || warehouse AS k, qty")->pluck('qty', 'k')->all();
        $events = $this->events(['shopee', 'tiktok', 'web']);
        $this->assertCount(250, $events);

        foreach ($events as $i => $event) {
            app(OrderProcessor::class)->process($event);

            $moved = DB::table('stock_movements')->where('reason', '<>', 'opening')
                ->selectRaw("sku || ' ' || warehouse AS k, SUM(delta)::int AS n")->groupBy('sku', 'warehouse')->pluck('n', 'k');
            foreach (DB::table('inventory')->get() as $row) {
                $key = "{$row->sku} {$row->warehouse}";
                $at = "{$key} sau sự kiện {$i}: {$event->channel} {$event->externalId} {$event->type->value}";

                $this->assertGreaterThanOrEqual(0, $row->qty, $at);
                $this->assertSame($opening[$key] + ($moved[$key] ?? 0), $row->qty, $at);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function negativeWrites(): iterable
    {
        yield 'sửa thành số âm' => ["UPDATE inventory SET qty = -1 WHERE sku = 'SP005' AND warehouse = 'HN'"];
        yield 'trừ quá số đang có' => ["UPDATE inventory SET qty = qty - 4 WHERE sku = 'SP005' AND warehouse = 'HN'"];
        yield 'thêm dòng âm' => ["INSERT INTO inventory (sku, warehouse, qty, min_qty) VALUES ('MOI', 'HN', -1, 0)"];
    }

    #[DataProvider('negativeWrites')]
    public function test_database_refuses_negative_stock(string $sql): void
    {
        DB::table('products')->insert(['sku' => 'MOI', 'name' => 'Sản phẩm mới', 'price' => 1]);

        try {
            DB::transaction(fn () => DB::statement($sql));
            $this->fail('Database phải từ chối tồn âm');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inventory_qty_not_negative', $e->getMessage());
        }
        $this->assertSame(3, DB::table('inventory')->where(['sku' => 'SP005', 'warehouse' => 'HN'])->value('qty'));
    }
}
