<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Nạp sản phẩm và tồn đầu kỳ. Chạy lại không ghi đè tồn đang có. */
class InitialStockSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $products = array_map(fn ($row) => [
                'sku' => $row['ma_sp'],
                'name' => $row['ten_sp'],
                'price' => (int) $row['gia_ban'],
            ], $this->readCsv(database_path('data/san_pham.csv')));

            DB::table('products')->upsert($products, ['sku'], ['name', 'price']);

            foreach ($this->readCsv(database_path('data/ton_kho_dau_ky.csv')) as $row) {
                $inserted = DB::table('inventory')->insertOrIgnore([
                    'sku' => $row['ma_sp'],
                    'warehouse' => $row['kho'],
                    'qty' => (int) $row['ton_dau_ky'],
                    'min_qty' => (int) $row['ton_toi_thieu'],
                ]);

                if ($inserted) {
                    DB::table('stock_movements')->insert([
                        'sku' => $row['ma_sp'],
                        'warehouse' => $row['kho'],
                        'delta' => (int) $row['ton_dau_ky'],
                        'reason' => 'opening',
                    ]);
                }
            }
        });
    }

    /** @return list<array<string, string>> */
    private function readCsv(string $path): array
    {
        $content = file_get_contents($path) ?: throw new RuntimeException("Không đọc được {$path}");
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // bỏ BOM
        $rows = array_map(fn ($line) => str_getcsv($line, escape: ''), preg_split('/\R/', trim($content)));
        $header = array_shift($rows);

        return array_map(fn ($row) => array_combine($header, $row), $rows);
    }
}
