<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\InitialStockSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/don-hang', '/don-bi-tu-choi', '/canh-bao', '/doanh-thu'];

    public function test_guests_are_sent_to_login(): void
    {
        foreach (self::PAGES as $page) {
            $this->get($page)->assertRedirect('/login');
        }
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'dung-mat-khau']);

        $this->post('/login', ['email' => $user->email, 'password' => 'sai'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'dung-mat-khau'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_pages_open_with_an_empty_database(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (self::PAGES as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_pages_show_imported_data(): void
    {
        $this->seed(InitialStockSeeder::class);
        $this->artisan('orders:import');
        $this->actingAs(User::factory()->create());

        $this->get('/?q=bếp')->assertSee('SP011')->assertSee('SP012')->assertDontSee('SP001');
        $this->get('/don-hang')->assertSee('trong 210');
        $this->get('/don-hang?channel=web&status=returned')->assertSee('WEB-0013')->assertSee('trong 2<', false);
        $this->get('/don-bi-tu-choi')->assertSee('WEB-0008')->assertSee('SP011: cần 3, còn 1')
            ->assertSee('Hà Nội')->assertSee('Hồ Chí Minh');
        $this->get('/canh-bao')->assertSee('SP005')->assertSee('SP011')->assertDontSee('SP010');

        $expected = DB::table('orders')->where('status', 'accepted')->sum('total');
        $this->get('/doanh-thu')->assertSee(number_format($expected, 0, ',', '.'));
    }

    public function test_rejected_page_lists_every_rejected_order_with_its_reason(): void
    {
        $this->seed(InitialStockSeeder::class);
        $this->artisan('orders:import');

        $this->get('/don-bi-tu-choi')->assertRedirect('/login');

        $html = $this->actingAs(User::factory()->create())->get('/don-bi-tu-choi')->assertOk()->getContent();
        $page = new DOMDocument;
        $page->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);

        $shown = [];
        foreach ((new DOMXPath($page))->query('//table[1]/tbody/tr') as $row) {
            $cells = array_map(fn ($cell) => trim(preg_replace('/\s+/u', ' ', $cell->textContent)), iterator_to_array($row->getElementsByTagName('td')));
            $shown[$cells[1]] = $cells[5];
        }

        $expected = [];
        foreach (json_decode(file_get_contents(base_path('tests/expected.json')), true)['rejected'] as $order) {
            $expected[$order['order']] = implode(' ', array_map(
                fn ($sku, $s) => "{$sku}: cần {$s[0]}, còn {$s[1]}", array_keys($order['short']), $order['short'],
            ));
        }
        $this->assertCount(23, $shown);
        $this->assertEquals($expected, $shown);
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes): Order
    {
        return Order::create($attributes + [
            'channel' => 'web', 'external_id' => uniqid(), 'warehouse' => 'HN',
            'status' => 'accepted', 'ordered_at' => '2026-12-01 09:00', 'total' => 100,
        ]);
    }

    public function test_orders_can_be_filtered_by_each_field(): void
    {
        $this->actingAs(User::factory()->create());
        $this->order(['external_id' => 'DON-MOT', 'channel' => 'shopee', 'warehouse' => 'HN', 'status' => 'accepted']);
        $this->order(['external_id' => 'DON-HAI', 'channel' => 'tiktok', 'warehouse' => 'HCM', 'status' => 'cancelled']);

        foreach (['q=mot', 'channel=shopee', 'warehouse=HN', 'status=accepted'] as $query) {
            $this->get("/don-hang?{$query}")->assertSee('DON-MOT')->assertDontSee('DON-HAI');
        }
    }

    public function test_bad_query_values_do_not_break_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/don-hang?status=khong-co')->assertSessionHasErrors('status');
        $this->get('/don-hang?q[]=x')->assertSessionHasErrors('q');
        $this->get('/?q[]=x')->assertSessionHasErrors('q');
        $this->get('/don-hang?page=999')->assertOk();
    }

    public function test_orders_are_split_into_pages(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (range(1, 26) as $i) {
            $this->order(['external_id' => sprintf('DON-%02d', $i), 'ordered_at' => "2026-12-{$i} 09:00"]);
        }

        $this->get('/don-hang')->assertSee('DON-26')->assertDontSee('DON-01');
        $this->get('/don-hang?page=2')->assertSee('DON-01')->assertDontSee('DON-26');
    }

    public function test_revenue_counts_only_active_orders_by_vietnam_day(): void
    {
        $this->order(['ordered_at' => '2026-12-01 23:59', 'total' => 100]);
        $this->order(['ordered_at' => '2026-12-02 00:01', 'total' => 200]);
        $this->order(['ordered_at' => '2026-12-02 10:00', 'total' => 300, 'channel' => 'shopee']);
        foreach (['rejected', 'cancelled', 'returned'] as $status) {
            $this->order(['status' => $status, 'total' => 9999]);
        }

        $this->assertSame(
            [['2026-12-01', 'web', 100], ['2026-12-02', 'shopee', 300], ['2026-12-02', 'web', 200]],
            DB::table('revenue_daily')->orderBy('day')->orderBy('channel')->get()
                ->map(fn ($r) => [$r->day, $r->channel, $r->revenue])->all(),
        );
    }

    public function test_channel_text_is_escaped(): void
    {
        $this->actingAs(User::factory()->create());
        $this->order(['external_id' => '<script>alert(1)</script>']);

        $this->get('/don-hang')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_login_is_limited_after_many_attempts(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post('/login', ['email' => 'a@example.com', 'password' => 'sai'])->assertRedirect();
        }

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'sai'])->assertTooManyRequests();
    }
}
