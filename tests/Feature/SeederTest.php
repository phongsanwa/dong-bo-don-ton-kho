<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InitialStockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_and_opening_stock_are_loaded(): void
    {
        $this->seed(InitialStockSeeder::class);

        $this->assertDatabaseCount('products', 20);
        $this->assertDatabaseCount('inventory', 40);
        $this->assertDatabaseHas('products', ['sku' => 'SP001', 'name' => 'Quạt điều hoà 40L', 'price' => 2990000]);
        $this->assertDatabaseHas('inventory', ['sku' => 'SP011', 'warehouse' => 'HN', 'qty' => 3, 'min_qty' => 10]);
    }

    public function test_bom_in_csv_files_does_not_break_the_first_column(): void
    {
        foreach (['san_pham.csv', 'ton_kho_dau_ky.csv'] as $file) {
            $this->assertStringStartsWith("\xEF\xBB\xBFma_sp,", file_get_contents(database_path("data/{$file}")), $file);
        }

        $this->seed(InitialStockSeeder::class);

        $expected = array_map(fn ($n) => sprintf('SP%03d', $n), range(1, 20));
        $this->assertSame($expected, DB::table('products')->orderBy('sku')->pluck('sku')->all());
        $this->assertSame($expected, DB::table('inventory')->distinct()->orderBy('sku')->pluck('sku')->all());
    }

    public function test_seeding_again_keeps_current_stock(): void
    {
        $this->seed(InitialStockSeeder::class);
        DB::table('inventory')->where(['sku' => 'SP001', 'warehouse' => 'HN'])->update(['qty' => 7]);
        $this->seed(InitialStockSeeder::class);

        $this->assertDatabaseHas('inventory', ['sku' => 'SP001', 'warehouse' => 'HN', 'qty' => 7]);
        $this->assertDatabaseCount('stock_movements', 40);
    }

    public function test_demo_user_is_created_once_with_a_hashed_password(): void
    {
        config(['app.demo_user' => ['email' => 'demo@example.com', 'password' => 'bi-mat']]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check('bi-mat', User::first()->password));
    }

    public function test_no_demo_user_without_configuration(): void
    {
        config(['app.demo_user' => ['email' => null, 'password' => null]]);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::count());
    }
}
