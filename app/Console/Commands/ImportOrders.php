<?php

namespace App\Console\Commands;

use App\Channels\ShopeeAdapter;
use App\Channels\TiktokAdapter;
use App\Channels\WebsiteAdapter;
use App\Services\OrderProcessor;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;

class ImportOrders extends Command
{
    protected $signature = 'orders:import
        {dir? : Thư mục chứa 3 file đơn, mặc định là database/data}
        {--file=* : Đường dẫn từng file, thay cho thư mục. Cần đủ cả 3 file, thứ tự tuỳ ý}';

    protected $description = 'Nạp đơn của cả 3 kênh, gộp lại và xử lý theo thứ tự thời gian';

    private const FILES = [
        'don_shopee.json' => ShopeeAdapter::class,
        'don_tiktok.json' => TiktokAdapter::class,
        'don_web.json' => WebsiteAdapter::class,
    ];

    private const LABELS = [
        OrderProcessor::ACCEPTED => 'Đơn mới, đã trừ tồn',
        OrderProcessor::REJECTED => 'Từ chối vì thiếu tồn',
        OrderProcessor::DUPLICATE => 'Gửi trùng, bỏ qua',
        OrderProcessor::RESTOCKED => 'Huỷ/hoàn, đã cộng lại tồn',
        OrderProcessor::IGNORED => 'Huỷ/hoàn, không làm đổi tồn',
        OrderProcessor::INVALID => 'Dữ liệu lỗi',
    ];

    public function handle(OrderProcessor $processor): int
    {
        $dir = $this->argument('dir') ?? database_path('data');
        $paths = $this->option('file') ?: array_map(fn ($name) => "{$dir}/{$name}", array_keys(self::FILES));

        // Nhận ra kênh qua tên file.
        $names = array_map(basename(...), $paths);
        if (count($names) !== count(self::FILES) || array_diff(array_keys(self::FILES), $names)) {
            $this->error('Cần đúng 3 file: '.implode(', ', array_keys(self::FILES)).'. Chưa xử lý đơn nào.');

            return self::FAILURE;
        }

        // Đọc đủ cả 3 file rồi mới xử lý: thiếu một kênh sẽ làm sai thứ tự và sai tồn.
        $batches = [];
        foreach (array_combine($names, $paths) as $file => $path) {
            $content = @file_get_contents($path);
            if ($content === false) {
                $this->error("Không đọc được {$path}. Chưa xử lý đơn nào.");

                return self::FAILURE;
            }

            try {
                $rows = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $content), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $this->error("{$file} không phải JSON hợp lệ: {$e->getMessage()}. Chưa xử lý đơn nào.");

                return self::FAILURE;
            }

            if (! is_array($rows) || ! array_is_list($rows)) {
                $this->error("{$file} phải là một danh sách đơn. Chưa xử lý đơn nào.");

                return self::FAILURE;
            }

            $batches[] = [app(self::FILES[$file]), $rows];
        }

        $counts = array_fill_keys(array_keys(self::LABELS), 0);
        $events = [];

        foreach ($batches as [$adapter, $rows]) {
            foreach ($rows as $raw) {
                try {
                    $events[] = $adapter->toEvent(is_array($raw) ? $raw : []);
                } catch (InvalidArgumentException $e) {
                    $processor->logInvalid($adapter->channel(), is_array($raw) ? $adapter->externalId($raw) : null, $e->getMessage(), $raw);
                    $counts[OrderProcessor::INVALID]++;
                }
            }
        }

        // Trùng thời gian: Shopee, TikTok, Web, rồi đến vị trí trong file (usort giữ nguyên thứ tự).
        $rank = array_flip(array_map(fn ($adapter) => app($adapter)->channel(), array_values(self::FILES)));
        usort($events, fn ($a, $b) => [$a->occurredAt, $rank[$a->channel]] <=> [$b->occurredAt, $rank[$b->channel]]);

        foreach ($events as $event) {
            try {
                $counts[$processor->process($event)]++;
            } catch (InvalidArgumentException $e) {
                $processor->logInvalid($event->channel, $event->externalId, $e->getMessage(), $event->raw);
                $counts[OrderProcessor::INVALID]++;
            }
        }

        $this->table(['Kết quả', 'Số lượt gửi'], array_map(
            fn ($result) => [self::LABELS[$result], $counts[$result]],
            array_keys($counts),
        ));
        $this->info('Tổng: '.array_sum($counts).' lượt gửi');

        return self::SUCCESS;
    }
}
