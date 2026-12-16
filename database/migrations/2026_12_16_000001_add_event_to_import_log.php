<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lưu loại và thời gian của lượt gửi, để nhận ra đơn đã bị huỷ/hoàn trước khi lượt tạo tới. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_log', function (Blueprint $table) {
            $table->string('event_type', 20)->nullable();
            $table->timestampTz('occurred_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_log', function (Blueprint $table) {
            $table->dropColumn(['event_type', 'occurred_at']);
        });
    }
};
