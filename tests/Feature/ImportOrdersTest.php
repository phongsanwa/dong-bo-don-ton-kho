<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportOrdersTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/import-'.uniqid());
        File::makeDirectory($this->dir, recursive: true);

        DB::table('products')->insert(['sku' => 'A', 'name' => 'Sản phẩm A', 'price' => 100]);
        DB::table('inventory')->insert(['sku' => 'A', 'warehouse' => 'HN', 'qty' => 1, 'min_qty' => 0]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function shopee(string $id, string $time, string $status = 'READY_TO_SHIP', string $sku = 'A'): array
    {
        return [
            'order_sn' => $id, 'order_status' => $status, 'update_time' => strtotime("{$time} +07:00"), 'warehouse_code' => 'WH_HN',
            'item_list' => [['model_sku' => $sku, 'model_quantity_purchased' => 1, 'model_discounted_price' => 100]],
        ];
    }

    private function tiktok(string $id, string $time): array
    {
        return ['data' => [
            'order_id' => $id, 'status' => 'AWAITING_SHIPMENT', 'update_time' => str_replace(' ', 'T', $time).':00+07:00',
            'fulfillment' => ['warehouse' => ['name' => 'Kho Hà Nội']],
            'line_items' => [['seller_sku' => 'A', 'quantity' => 1, 'sale_price' => '100']],
        ]];
    }

    private function web(string $id, string $time): array
    {
        return [
            'ma_don' => $id, 'trang_thai' => 'moi', 'thoi_gian' => date('d/m/Y H:i', strtotime($time)), 'kho_xuat' => 'HN',
            'san_pham' => [['ma' => 'A', 'sl' => 1, 'don_gia' => 100]],
        ];
    }

    private function files(mixed $shopee = [], mixed $tiktok = [], mixed $web = []): void
    {
        foreach (['shopee' => $shopee, 'tiktok' => $tiktok, 'web' => $web] as $channel => $data) {
            file_put_contents("{$this->dir}/don_{$channel}.json", is_string($data) ? $data : json_encode($data));
        }
    }

    public function test_earliest_order_across_channels_gets_the_last_unit(): void
    {
        $this->files(
            [$this->shopee('S', '2026-12-01 11:00')],
            [$this->tiktok('T', '2026-12-01 10:00')],
            [$this->web('W', '2026-12-01 09:00')],
        );
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(['W'], Order::where('status', 'accepted')->pluck('external_id')->all());
        $this->assertSame(2, Order::where('status', 'rejected')->count());
    }

    public function test_events_inside_one_file_are_sorted_by_time(): void
    {
        $this->files([
            $this->shopee('S', '2026-12-02 09:00', 'CANCELLED'),
            $this->shopee('S', '2026-12-01 09:00'),
        ]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertDatabaseHas('orders', ['external_id' => 'S', 'status' => 'cancelled']);
        $this->assertDatabaseHas('inventory', ['sku' => 'A', 'qty' => 1]);
    }

    public function test_same_time_is_processed_shopee_tiktok_web(): void
    {
        $time = '2026-12-01 09:00';
        $this->files([$this->shopee('S', $time)], [$this->tiktok('T', $time)], [$this->web('W', $time)]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(['S', 'T', 'W'], DB::table('import_log')->orderBy('id')->pluck('external_id')->all());
    }

    /** Ba đơn cùng giờ tranh một sản phẩm: đổi thứ tự file thì người được mua vẫn không đổi. */
    public function test_file_order_does_not_change_who_wins_a_tie(): void
    {
        $time = '2026-12-01 09:00';
        $this->files([$this->shopee('S', $time)], [$this->tiktok('T', $time)], [$this->web('W', $time)]);

        $this->artisan('orders:import', ['--file' => [
            "{$this->dir}/don_web.json", "{$this->dir}/don_tiktok.json", "{$this->dir}/don_shopee.json",
        ]])->assertSuccessful();

        $this->assertSame(['S', 'T', 'W'], DB::table('import_log')->orderBy('id')->pluck('external_id')->all());
        $this->assertSame(['S'], Order::where('status', 'accepted')->pluck('external_id')->all());
    }

    public function test_file_list_must_contain_each_channel_once(): void
    {
        $this->files([$this->shopee('S', '2026-12-01 09:00')]);
        [$shopee, $tiktok, $web] = array_map(fn ($c) => "{$this->dir}/don_{$c}.json", ['shopee', 'tiktok', 'web']);

        foreach ([[$shopee], [$shopee, $tiktok], [$shopee, $shopee, $web], [$shopee, $tiktok, $web, $web], [$shopee, $tiktok, 'la.json']] as $files) {
            $this->artisan('orders:import', ['--file' => $files])->assertFailed();
        }
        $this->assertDatabaseCount('import_log', 0);
    }

    public function test_order_cancelled_before_it_was_created_takes_no_stock(): void
    {
        $this->files([
            $this->shopee('S', '2026-12-01 10:00'),
            $this->shopee('S', '2026-12-01 09:00', 'CANCELLED'),
        ]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertClosedWithoutStock('cancelled', 'Đơn đã huỷ trước khi lượt tạo tới, không trừ tồn', '10:00', '09:00');
    }

    /** Lượt hoàn được nạp trước, lượt tạo (có giờ sớm hơn) tới ở lần nạp sau. */
    public function test_order_returned_in_an_earlier_import_takes_no_stock(): void
    {
        $this->files([$this->shopee('S', '2026-12-01 10:00', 'TO_RETURN')]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();
        $this->assertSame(0, Order::count());

        $this->files([$this->shopee('S', '2026-12-01 09:00')]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertClosedWithoutStock('returned', 'Đơn đã hoàn trước khi lượt tạo tới, không trừ tồn', '09:00', '10:00');
    }

    private function assertClosedWithoutStock(string $status, string $reason, string $ordered, string $closed): void
    {
        $this->assertSame([
            ['ignored', 'Huỷ/hoàn một đơn chưa từng nhận'],
            ['ignored', $reason],
        ], DB::table('import_log')->orderBy('id')->get()->map(fn ($r) => [$r->result, $r->reason])->all());

        $order = Order::sole();
        $this->assertSame([$status, $ordered, $closed], [$order->status, $order->ordered_at->format('H:i'), $order->closed_at->format('H:i')]);
        $this->assertSame(1, DB::table('inventory')->where('sku', 'A')->value('qty'));
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('revenue_daily', 0);
    }

    public function test_bad_entries_are_logged_and_the_rest_still_runs(): void
    {
        $sent = [
            'không phải đơn',
            null,
            ['order_sn' => ['x']],
            $this->shopee('LA', '2026-12-01 08:00', 'SHIPPED'),
            $this->shopee('MA-LA', '2026-12-01 08:30', sku: 'KHONG-CO'),
            $this->shopee('TOT', '2026-12-01 09:00'),
        ];
        $this->files($sent);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(5, DB::table('import_log')->where('result', 'invalid')->count());
        $this->assertDatabaseHas('import_log', ['external_id' => 'LA', 'reason' => 'trạng thái lạ: "SHIPPED"']);
        $this->assertSame(['TOT'], Order::pluck('external_id')->all());
        $this->assertSame(
            self::comparable($sent),
            self::comparable(DB::table('import_log')->pluck('raw')->map(fn ($raw) => json_decode($raw, true))),
        );
    }

    public function test_unknown_sku_warehouse_and_status_are_logged_for_every_channel(): void
    {
        $time = '2026-12-01 08:00';
        $bad = ['shopee' => [], 'tiktok' => [], 'web' => []];
        foreach ([
            'shopee' => ['order_sn', 'item_list.0.model_sku', 'warehouse_code', 'order_status'],
            'tiktok' => ['data.order_id', 'data.line_items.0.seller_sku', 'data.fulfillment.warehouse.name', 'data.status'],
            'web' => ['ma_don', 'san_pham.0.ma', 'kho_xuat', 'trang_thai'],
        ] as $channel => [$id, $sku, $warehouse, $status]) {
            foreach (['MA' => $sku, 'KHO' => $warehouse, 'TT' => $status] as $code => $path) {
                $raw = $this->{$channel}("{$channel}-{$code}", $time);
                data_set($raw, $path, 'LA');
                $bad[$channel][] = $raw;
            }
        }
        $bad['web'][] = $this->web('TOT', '2026-12-01 09:00');

        $this->files(...$bad);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $logged = DB::table('import_log')->where('result', 'invalid')->pluck('reason', 'external_id');
        $this->assertCount(9, $logged);
        foreach (['shopee', 'tiktok', 'web'] as $channel) {
            $this->assertSame('mã không có ở kho HN: LA', $logged["{$channel}-MA"]);
            $this->assertSame('kho lạ: "LA"', $logged["{$channel}-KHO"]);
            $this->assertSame('trạng thái lạ: "LA"', $logged["{$channel}-TT"]);
        }
        $this->assertSame(['TOT'], Order::pluck('external_id')->all());
        $this->assertSame(1, DB::table('stock_movements')->count());
    }

    public function test_repeated_and_unknown_cancellations_are_logged_without_restocking(): void
    {
        $this->files([
            $this->shopee('S', '2026-12-01 09:00'),
            $this->shopee('S', '2026-12-01 10:00', 'CANCELLED'),
            $this->shopee('S', '2026-12-01 11:00', 'CANCELLED'),
            $this->shopee('S', '2026-12-01 12:00', 'TO_RETURN'),
            $this->shopee('CHUA-TAO', '2026-12-01 13:00', 'CANCELLED'),
        ]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame([
            ['S', 'accepted', null],
            ['S', 'restocked', null],
            ['S', 'ignored', 'Đơn đã huỷ từ trước, không cộng lại tồn'],
            ['S', 'ignored', 'Đơn đã huỷ từ trước, không cộng lại tồn'],
            ['CHUA-TAO', 'ignored', 'Huỷ/hoàn một đơn chưa từng nhận'],
        ], DB::table('import_log')->orderBy('id')->get()->map(fn ($r) => [$r->external_id, $r->result, $r->reason])->all());
        $this->assertSame(1, DB::table('inventory')->where('sku', 'A')->value('qty'));
        $this->assertSame(['S' => 'cancelled'], Order::pluck('status', 'external_id')->all());
    }

    /** 00:30 ngày 02/12 ở Việt Nam vẫn là 17:30 ngày 01/12 theo UTC. */
    public function test_revenue_uses_the_vietnam_day_and_only_active_orders(): void
    {
        DB::table('inventory')->update(['qty' => 10]);
        $utc = $this->tiktok('T', '2026-12-01 17:30');
        $utc['data']['update_time'] = '2026-12-01T17:30:00+00:00';
        $tooMany = $this->web('TU-CHOI', '2026-12-02 08:00');
        $tooMany['san_pham'][0]['sl'] = 99;

        $this->files(
            [
                $this->shopee('S', '2026-12-02 00:30'),
                $this->shopee('HUY', '2026-12-02 01:00'), $this->shopee('HUY', '2026-12-02 02:00', 'CANCELLED'),
                $this->shopee('HOAN', '2026-12-02 01:00'), $this->shopee('HOAN', '2026-12-03 02:00', 'TO_RETURN'),
            ],
            [$utc],
            [$this->web('W1', '2026-12-01 23:59'), $this->web('W2', '2026-12-02 00:30'), $tooMany],
        );
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(
            ['HOAN' => 'returned', 'HUY' => 'cancelled', 'TU-CHOI' => 'rejected'],
            Order::where('status', '<>', 'accepted')->orderBy('external_id')->pluck('status', 'external_id')->all(),
        );
        $this->assertSame([
            ['2026-12-01', 'web', 1, 100],
            ['2026-12-02', 'shopee', 1, 100],
            ['2026-12-02', 'tiktok', 1, 100],
            ['2026-12-02', 'web', 1, 100],
        ], DB::table('revenue_daily')->orderBy('day')->orderBy('channel')->get()
            ->map(fn ($r) => [$r->day, $r->channel, $r->orders, $r->revenue])->all());
    }

    public function test_file_with_bom_is_read(): void
    {
        $this->files("\xEF\xBB\xBF".json_encode([$this->shopee('S', '2026-12-01 09:00')]));
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(1, Order::count());
    }

    public function test_one_unusable_file_stops_the_whole_import(): void
    {
        foreach (['{hỏng', '{"a": 1}', '"chữ"'] as $content) {
            $this->files([$this->shopee('S', '2026-12-01 09:00')], web: $content);

            $this->artisan('orders:import', ['dir' => $this->dir])->assertFailed();
            $this->assertDatabaseCount('import_log', 0);
        }
    }

    public function test_empty_files_are_fine(): void
    {
        $this->files();

        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();
        $this->assertSame(0, Order::count());
    }

    /** AC-08: tồn, trạng thái của từng đơn và danh sách dưới mức tối thiểu giữ nguyên sau lần nạp thứ hai. */
    public function test_importing_again_keeps_stock_every_status_and_the_low_stock_list(): void
    {
        DB::table('inventory')->update(['min_qty' => 1]);
        $this->files([
            $this->shopee('HUY', '2026-12-01 08:00'), $this->shopee('HUY', '2026-12-01 08:30', 'CANCELLED'),
            $this->shopee('BAN', '2026-12-01 09:00'),
            $this->shopee('THIEU', '2026-12-01 10:00'),
        ]);

        foreach (['lần 1', 'lần 2'] as $time) {
            $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

            $this->assertSame(0, DB::table('inventory')->value('qty'), $time);
            $this->assertSame(
                ['BAN' => 'accepted', 'HUY' => 'cancelled', 'THIEU' => 'rejected'],
                Order::orderBy('external_id')->pluck('status', 'external_id')->all(), $time,
            );
            $this->assertSame([['A', 'HN']], DB::table('low_stock')->get()->map(fn ($r) => [$r->sku, $r->warehouse])->all(), $time);
        }
    }

    /** AC-09: Shopee gửi 02:00 UTC, TikTok gửi +07:00, website không ghi múi giờ. */
    public function test_orders_page_shows_vietnam_time_for_every_channel(): void
    {
        $shopee = $this->shopee('DON-S', '2026-12-01 09:00');
        $shopee['update_time'] = gmmktime(2, 0, 0, 12, 1, 2026);
        $this->files([$shopee], [$this->tiktok('DON-T', '2026-12-01 13:05')], [$this->web('DON-W', '2026-12-01 15:52')]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->actingAs(User::factory()->create())->get('/don-hang')->assertSeeInOrder([
            '01/12/2026 15:52', 'DON-W', '01/12/2026 13:05', 'DON-T', '01/12/2026 09:00', 'DON-S',
        ]);
    }

    /** AC-10: đơn chưa hiển thị khi mới có lượt huỷ/hoàn; có lượt tạo thì hiện là Đã huỷ hoặc Đã hoàn. */
    public function test_order_closed_before_creation_is_shown_as_cancelled_or_returned(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['CANCELLED' => '<span class="status cancelled">Đã huỷ</span>', 'TO_RETURN' => '<span class="status returned">Đã hoàn</span>'] as $status => $shown) {
            $this->files([$this->shopee("DON-{$status}", '2026-12-01 08:00', $status)]);
            $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();
            $this->get("/don-hang?q=DON-{$status}")->assertDontSee('<td class="code">', false);

            $this->files([$this->shopee("DON-{$status}", '2026-12-01 09:00')]);
            $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();
            $this->get("/don-hang?q=DON-{$status}")->assertSeeInOrder(["<td class=\"code\">DON-{$status}", $shown], false);
        }
        $this->assertSame(1, DB::table('inventory')->value('qty'));
    }

    /** AC-13: huỷ hoặc hoàn vào ngày khác làm giảm doanh thu của ngày tạo đơn, không đụng tới ngày huỷ/hoàn. */
    public function test_closing_an_order_later_lowers_revenue_of_the_day_it_was_placed(): void
    {
        DB::table('inventory')->update(['qty' => 10]);
        $revenue = fn () => DB::table('revenue_daily')->where('channel', 'shopee')->orderBy('day')->pluck('revenue', 'day')->all();

        foreach (['CANCELLED', 'TO_RETURN'] as $i => $status) {
            [$placed, $closed] = [['2026-12-01', '2026-12-02'], ['2026-12-03', '2026-12-04']][$i];
            $this->files([
                $this->shopee("GIU-{$i}", "{$placed} 08:00"), $this->shopee("DONG-{$i}", "{$placed} 09:00"),
                $this->shopee("KHAC-{$i}", "{$closed} 08:00"),
            ]);
            $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();
            $before = $revenue();
            $this->assertSame([200, 100], [$before[$placed], $before[$closed]]);

            $this->files([$this->shopee("DONG-{$i}", "{$closed} 10:00", $status)]);
            $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

            $after = $revenue();
            $this->assertSame([200 - 100, 100], [$after[$placed], $after[$closed]]);
        }
    }
}
