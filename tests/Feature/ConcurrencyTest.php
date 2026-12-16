<?php

namespace Tests\Feature;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Database\Seeders\InitialStockSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Chạy hai lệnh orders:import thật ở hai tiến trình. Test giữ khoá dòng tồn SP005 cho tới khi
 * cả hai tiến trình cùng phải chờ rồi mới thả, nên chúng chắc chắn tranh nhau.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Kho được tạo trong migration nên không xoá. */
    protected array $exceptTables = ['migrations', 'warehouses'];

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/song-song-'.uniqid());
        $this->seed(InitialStockSeeder::class);
    }

    protected function tearDown(): void
    {
        // Dữ liệu ở đây được ghi thật, phải dọn để các test khác bắt đầu từ database trống.
        $this->truncateTablesForAllConnections();
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** Tạo thư mục chứa một đơn website mua SP005 ở Hà Nội. */
    private function orderDir(string $id, int $qty): string
    {
        $dir = "{$this->dir}/{$id}";
        File::makeDirectory($dir, recursive: true);
        file_put_contents("{$dir}/don_shopee.json", '[]');
        file_put_contents("{$dir}/don_tiktok.json", '[]');
        file_put_contents("{$dir}/don_web.json", json_encode([[
            'ma_don' => $id, 'trang_thai' => 'moi', 'thoi_gian' => '01/12/2026 09:00', 'kho_xuat' => 'HN',
            'san_pham' => [['ma' => 'SP005', 'sl' => $qty, 'don_gia' => 3290000]],
        ]]));

        return $dir;
    }

    /** @param list<string> $dirs */
    private function importTogether(array $dirs): void
    {
        $db = config('database.connections.pgsql');
        $this->assertSame(['127.0.0.1', 'dong_bo_test'], [$db['host'], $db['database']]);
        $env = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '', 'DB_HOST' => $db['host'], 'DB_PORT' => $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'DB_SSLMODE' => 'prefer',
        ];

        DB::beginTransaction();
        DB::select("SELECT qty FROM inventory WHERE sku = 'SP005' AND warehouse = 'HN' FOR UPDATE");

        $ended = $transactions = [];
        $processes = array_map(function ($dir) use ($env) {
            $process = new Process([PHP_BINARY, 'artisan', 'orders:import', $dir], base_path(), $env, timeout: 60);
            $process->start();

            return $process;
        }, $dirs);

        try {
            $deadline = microtime(true) + 30;
            do {
                usleep(50_000);
                DB::select('SELECT pg_stat_clear_snapshot()'); // không thì cả transaction chỉ thấy số liệu cũ
                $transactions = DB::select(<<<'SQL'
                    SELECT pid, EXTRACT(EPOCH FROM xact_start)::float AS started FROM pg_stat_activity
                    WHERE datname = current_database() AND wait_event_type = 'Lock' ORDER BY xact_start
                SQL);
            } while (count($transactions) < count($dirs) && microtime(true) < $deadline);
        } finally {
            $released = microtime(true);
            DB::rollBack();
            while (count($ended) < count($processes)) {
                foreach ($processes as $i => $process) {
                    $process->checkTimeout();
                    if (! isset($ended[$i]) && ! $process->isRunning()) {
                        $ended[$i] = microtime(true);
                    }
                }
                usleep(1_000);
            }
        }

        $started = array_map(fn ($process) => $process->getStartTime(), $processes);
        $this->printTimes($started, $ended, $transactions, $released);

        $this->assertCount(count($dirs), $transactions, 'Các tiến trình chưa thật sự tranh nhau');
        $this->assertLessThan(min($ended), max($started), 'Hai tiến trình không chạy chồng nhau');
        $this->assertLessThan($released, max(array_column($transactions, 'started')), 'Hai transaction không mở cùng lúc');
        foreach ($processes as $process) {
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        }
    }

    /** In mốc thời gian để thấy hai tiến trình chạy chồng nhau. */
    private function printTimes(array $started, array $ended, array $transactions, float $released): void
    {
        $time = fn (float $t) => CarbonImmutable::createFromTimestamp($t, config('app.timezone'))->format('H:i:s.v');
        $lines = ["\n  {$this->name()}"];
        foreach ($started as $i => $start) {
            $lines[] = sprintf('    tiến trình %d      bắt đầu %s  kết thúc %s', $i + 1, $time($start), $time($ended[$i]));
        }
        foreach ($transactions as $row) {
            $lines[] = sprintf('    transaction %-6d mở %s, đang chờ khoá', $row->pid, $time($row->started));
        }
        $lines[] = "    thả khoá {$time($released)}; cùng chạy ".round((min($ended) - max($started)) * 1000).' ms';

        fwrite(STDERR, implode("\n", $lines)."\n");
    }

    private function stock(): int
    {
        return DB::table('inventory')->where(['sku' => 'SP005', 'warehouse' => 'HN'])->value('qty');
    }

    /** @return list<string> */
    private function results(): array
    {
        return DB::table('import_log')->orderBy('result')->pluck('result')->all();
    }

    public function test_two_processes_with_the_same_order_take_stock_once(): void
    {
        $dir = $this->orderDir('CUNG-DON', 2);

        $this->importTogether([$dir, $dir]);

        $this->assertSame(['accepted', 'duplicate'], $this->results());
        $this->assertSame(1, $this->stock());
        $this->assertSame(1, Order::count());
        $this->assertSame([-2], DB::table('stock_movements')->where('reason', 'order')->pluck('delta')->all());
    }

    public function test_only_one_of_two_orders_gets_the_last_sp005(): void
    {
        $this->artisan('orders:import', ['dir' => $this->orderDir('MUA-TRUOC', 2)])->assertSuccessful();
        $this->assertSame(1, $this->stock());

        $this->importTogether([$this->orderDir('DON-A', 1), $this->orderDir('DON-B', 1)]);

        $this->assertSame(['accepted', 'accepted', 'rejected'], $this->results());
        $this->assertSame(0, $this->stock());
        $this->assertSame(1, Order::whereIn('external_id', ['DON-A', 'DON-B'])->where('status', 'accepted')->count());
        $this->assertSame(
            [['sku' => 'SP005', 'need' => 1, 'available' => 0]],
            array_map(fn ($s) => ['sku' => $s['sku'], 'need' => $s['need'], 'available' => $s['available']], Order::where('status', 'rejected')->sole()->shortages),
        );
    }
}
