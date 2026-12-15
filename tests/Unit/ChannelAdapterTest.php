<?php

namespace Tests\Unit;

use App\Channels\EventType;
use App\Channels\ShopeeAdapter;
use App\Channels\TiktokAdapter;
use App\Channels\WebsiteAdapter;
use InvalidArgumentException;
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

    public function test_unknown_values_are_rejected_instead_of_guessed(): void
    {
        $bad = [
            ['order_status' => 'SHIPPED'],
            ['order_status' => null],
            ['warehouse_code' => 'WH_DN'],
            ['update_time' => null],
            ['order_sn' => null],
            ['item_list' => []],
            ['item_list' => [['model_sku' => 'SP001', 'model_quantity_purchased' => 0, 'model_discounted_price' => 1]]],
        ];

        foreach ($bad as $override) {
            try {
                (new ShopeeAdapter)->toEvent($this->shopee($override));
                $this->fail('Phải báo lỗi với '.json_encode($override));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
