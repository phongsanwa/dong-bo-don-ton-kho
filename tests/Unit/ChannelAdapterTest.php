<?php

namespace Tests\Unit;

use App\Channels\EventType;
use App\Channels\ShopeeAdapter;
use App\Channels\TiktokAdapter;
use App\Channels\WebsiteAdapter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ChannelAdapterTest extends TestCase
{
    private function shopee(array $override = []): array
    {
        return $override + [
            'order_sn' => 'A1', 'order_status' => 'READY_TO_SHIP', 'update_time' => 1796090400, 'warehouse_code' => 'WH_HN',
            'item_list' => [['model_sku' => 'SP001', 'model_quantity_purchased' => 2, 'model_discounted_price' => 100]],
        ];
    }

    private function tiktok(string $status = 'AWAITING_SHIPMENT'): array
    {
        return ['data' => [
            'order_id' => 'A1', 'status' => $status, 'update_time' => '2026-12-01T09:00:00+07:00',
            'fulfillment' => ['warehouse' => ['name' => 'Kho Hà Nội']],
            'line_items' => [['seller_sku' => 'SP001', 'quantity' => 2, 'sale_price' => '100']],
        ]];
    }

    private function web(string $status = 'moi'): array
    {
        return [
            'ma_don' => 'A1', 'trang_thai' => $status, 'thoi_gian' => '01/12/2026 09:00', 'kho_xuat' => 'HN',
            'san_pham' => [['ma' => 'SP001', 'sl' => 2, 'don_gia' => 100]],
        ];
    }

    public function test_three_channels_become_the_same_event(): void
    {
        $events = [
            (new ShopeeAdapter)->toEvent($this->shopee()),
            (new TiktokAdapter)->toEvent($this->tiktok()),
            (new WebsiteAdapter)->toEvent($this->web()),
        ];

        $this->assertSame(['shopee', 'tiktok', 'web'], array_column($events, 'channel'));

        foreach ($events as $event) {
            $this->assertSame('A1', $event->externalId);
            $this->assertSame(EventType::New, $event->type);
            $this->assertSame('HN', $event->warehouse);
            $this->assertSame('2026-12-01T09:00:00+07:00', $event->occurredAt->toIso8601String());
            $this->assertSame([['sku' => 'SP001', 'qty' => 2, 'price' => 100]], $event->items);
        }
    }

    public function test_cancel_and_return_statuses(): void
    {
        $this->assertSame(EventType::Cancelled, (new ShopeeAdapter)->toEvent($this->shopee(['order_status' => 'CANCELLED']))->type);
        $this->assertSame(EventType::Returned, (new ShopeeAdapter)->toEvent($this->shopee(['order_status' => 'TO_RETURN']))->type);
        $this->assertSame(EventType::Cancelled, (new TiktokAdapter)->toEvent($this->tiktok('CANCELLED'))->type);
        $this->assertSame(EventType::Returned, (new TiktokAdapter)->toEvent($this->tiktok('RETURN_COMPLETED'))->type);
        $this->assertSame(EventType::Cancelled, (new WebsiteAdapter)->toEvent($this->web('huy'))->type);
        $this->assertSame(EventType::Returned, (new WebsiteAdapter)->toEvent($this->web('hoan'))->type);
    }

    public function test_website_date_is_day_then_month(): void
    {
        $event = (new WebsiteAdapter)->toEvent(['thoi_gian' => '05/12/2026 00:11'] + $this->web());

        $this->assertSame('2026-12-05 00:11', $event->occurredAt->format('Y-m-d H:i'));
    }

    public function test_tiktok_time_in_another_timezone_is_converted(): void
    {
        $raw = $this->tiktok();
        $raw['data']['update_time'] = '2026-12-01T02:00:00+00:00';

        $this->assertSame('2026-12-01T09:00:00+07:00', (new TiktokAdapter)->toEvent($raw)->occurredAt->toIso8601String());
    }

    /** @return iterable<string, array{0: string, 1: string, 2: mixed}> kênh, đường dẫn tới trường, giá trị hỏng */
    public static function badValues(): iterable
    {
        $fields = [
            'shopee' => ['order_sn', 'order_status', 'warehouse_code', 'update_time', 'item_list', 'item_list.0', 'model_sku', 'model_quantity_purchased', 'model_discounted_price'],
            'tiktok' => ['data.order_id', 'data.status', 'data.fulfillment.warehouse.name', 'data.update_time', 'data.line_items', 'data.line_items.0', 'seller_sku', 'quantity', 'sale_price'],
            'web' => ['ma_don', 'trang_thai', 'kho_xuat', 'thoi_gian', 'san_pham', 'san_pham.0', 'ma', 'sl', 'don_gia'],
        ];

        foreach ($fields as $channel => [$id, $status, $warehouse, $time, $items, $line, $sku, $qty, $price]) {
            $cases = [
                'thiếu mã đơn' => [$id, null],
                'mã đơn rỗng' => [$id, ''],
                'mã đơn là mảng' => [$id, ['x']],
                'trạng thái lạ' => [$status, 'SHIPPED'],
                'thiếu trạng thái' => [$status, null],
                'trạng thái là mảng' => [$status, ['x']],
                'kho lạ' => [$warehouse, 'Đà Nẵng'],
                'thiếu kho' => [$warehouse, null],
                'kho là mảng' => [$warehouse, ['x']],
                'thiếu thời gian' => [$time, null],
                'thời gian là chữ' => [$time, 'hôm qua'],
                'không có sản phẩm' => [$items, []],
                'danh sách sản phẩm là chữ' => [$items, 'SP001'],
                'dòng sản phẩm là chữ' => [$line, 'SP001'],
                'thiếu mã sản phẩm' => ["{$line}.{$sku}", null],
                'số lượng bằng 0' => ["{$line}.{$qty}", 0],
                'số lượng âm' => ["{$line}.{$qty}", -1],
                'số lượng lẻ' => ["{$line}.{$qty}", 1.5],
                'thiếu số lượng' => ["{$line}.{$qty}", null],
                'số lượng là true' => ["{$line}.{$qty}", true],
                'giá âm' => ["{$line}.{$price}", -1],
                'giá là chữ' => ["{$line}.{$price}", 'abc'],
            ];

            foreach ($cases as $name => [$path, $value]) {
                yield "{$channel}: {$name}" => [$channel, $path, $value];
            }
        }

        yield 'web: ngày không tồn tại' => ['web', 'thoi_gian', '31/02/2026 09:00'];
        yield 'web: tháng 13' => ['web', 'thoi_gian', '01/13/2026 09:00'];
        yield 'web: giờ 25' => ['web', 'thoi_gian', '01/12/2026 25:00'];
        yield 'tiktok: ngày không tồn tại' => ['tiktok', 'data.update_time', '2026-02-31T09:00:00+07:00'];
        yield 'tiktok: thiếu múi giờ' => ['tiktok', 'data.update_time', '2026-12-01T09:00:00'];
    }

    #[DataProvider('badValues')]
    public function test_bad_value_is_reported_instead_of_guessed(string $channel, string $path, mixed $value): void
    {
        [$adapter, $raw] = match ($channel) {
            'shopee' => [new ShopeeAdapter, $this->shopee()],
            'tiktok' => [new TiktokAdapter, $this->tiktok()],
            'web' => [new WebsiteAdapter, $this->web()],
        };

        $target = &$raw;
        foreach (explode('.', $path) as $key) {
            $target = &$target[$key];
        }
        $target = $value;
        unset($target);

        $this->expectException(InvalidArgumentException::class);
        $adapter->toEvent($raw);
    }
}
