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
