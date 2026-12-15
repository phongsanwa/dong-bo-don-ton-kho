<?php

namespace Tests\Feature;

use App\Models\Order;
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

    public function test_bad_entries_are_logged_and_the_rest_still_runs(): void
    {
        $this->files([
            'không phải đơn',
            null,
            ['order_sn' => ['x']],
            $this->shopee('LA', '2026-12-01 08:00', 'SHIPPED'),
            $this->shopee('MA-LA', '2026-12-01 08:30', sku: 'KHONG-CO'),
            $this->shopee('TOT', '2026-12-01 09:00'),
        ]);
        $this->artisan('orders:import', ['dir' => $this->dir])->assertSuccessful();

        $this->assertSame(5, DB::table('import_log')->where('result', 'invalid')->count());
        $this->assertDatabaseHas('import_log', ['external_id' => 'LA', 'reason' => 'trạng thái lạ: "SHIPPED"']);
        $this->assertSame(['TOT'], Order::pluck('external_id')->all());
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
}
