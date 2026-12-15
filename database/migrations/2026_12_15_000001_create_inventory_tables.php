<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->string('sku', 20)->primary();
            $table->string('name');
            $table->unsignedBigInteger('price');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->string('name');
        });

        DB::table('warehouses')->insert([
            ['code' => 'HN', 'name' => 'Hà Nội'],
            ['code' => 'HCM', 'name' => 'Hồ Chí Minh'],
        ]);

        Schema::create('inventory', function (Blueprint $table) {
            $table->string('sku', 20);
            $table->string('warehouse', 10);
            $table->integer('qty');
            $table->integer('min_qty');
            $table->primary(['sku', 'warehouse']);
            $table->foreign('sku')->references('sku')->on('products');
            $table->foreign('warehouse')->references('code')->on('warehouses');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->string('external_id', 50);
            $table->string('warehouse', 10);
            $table->string('status', 20)->index();
            $table->timestampTz('ordered_at')->index();
            $table->timestampTz('closed_at')->nullable(); // lúc huỷ hoặc hoàn
            $table->unsignedBigInteger('total');
            $table->jsonb('shortages')->nullable(); // các mã thiếu khi bị từ chối
            $table->unique(['channel', 'external_id']);
            $table->foreign('warehouse')->references('code')->on('warehouses');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 20);
            $table->integer('qty');
            $table->unsignedBigInteger('price');
            $table->foreign('sku')->references('sku')->on('products');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 20);
            $table->string('warehouse', 10);
            $table->integer('delta');
            $table->string('reason', 20);
            $table->foreignId('order_id')->nullable()->constrained();
            $table->timestampTz('created_at')->useCurrent();
            $table->foreign(['sku', 'warehouse'])->references(['sku', 'warehouse'])->on('inventory');
            // Một đơn chỉ trừ một lần và chỉ cộng lại một lần cho mỗi mã.
            $table->unique(['order_id', 'sku', 'reason']);
        });

        Schema::create('import_log', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->string('external_id', 50)->nullable()->index();
            $table->string('result', 20)->index();
            $table->text('reason')->nullable();
            $table->jsonb('raw');
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement('ALTER TABLE inventory ADD CONSTRAINT inventory_qty_not_negative CHECK (qty >= 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_qty_positive CHECK (qty > 0)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('accepted', 'rejected', 'cancelled', 'returned'))");

        DB::statement(<<<'SQL'
            CREATE VIEW low_stock WITH (security_invoker = true) AS
            SELECT i.sku, p.name, i.warehouse, i.qty, i.min_qty
            FROM inventory i
            JOIN products p ON p.sku = i.sku
            WHERE i.qty < i.min_qty
        SQL);

        // Chỉ tính đơn còn hiệu lực: không tính đơn bị từ chối, huỷ, hoàn.
        DB::statement(<<<'SQL'
            CREATE VIEW revenue_daily WITH (security_invoker = true) AS
            SELECT (ordered_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date AS day,
                   channel,
                   COUNT(*) AS orders,
                   SUM(total)::bigint AS revenue
            FROM orders
            WHERE status = 'accepted'
            GROUP BY 1, 2
        SQL);

        // Supabase mở schema public qua Data API. Bật RLS mà không tạo policy nào
        // để chỉ ứng dụng này (kết nối bằng chủ sở hữu bảng) đọc ghi được.
        foreach (['migrations', 'users', 'password_reset_tokens', 'sessions', 'products', 'warehouses',
            'inventory', 'orders', 'order_items', 'stock_movements', 'import_log'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
        }
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS revenue_daily');
        DB::statement('DROP VIEW IF EXISTS low_stock');

        foreach (['import_log', 'stock_movements', 'order_items', 'orders', 'inventory', 'warehouses', 'products'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
