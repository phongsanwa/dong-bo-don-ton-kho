<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\InitialStockSeeder;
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
        $this->get('/don-bi-tu-choi')->assertSee('WEB-0008')->assertSee('SP011: cần 3, còn 1');
        $this->get('/canh-bao')->assertSee('SP005')->assertSee('SP011')->assertDontSee('SP010');

        $expected = DB::table('orders')->where('status', 'accepted')->sum('total');
        $this->get('/doanh-thu')->assertSee(number_format($expected, 0, ',', '.'));
    }
}
