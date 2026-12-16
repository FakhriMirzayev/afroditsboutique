<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Regression tests for the P0 security fixes. Everything here runs on the
 * in-memory test database; the records created below exist only for the
 * duration of a single test.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-2026';

    protected function setUp(): void
    {
        parent::setUp();

        // A failed login deliberately waits (timing-attack protection);
        // skip the real waiting so the lockout tests stay fast.
        Sleep::fake();
    }

    private function makeAdmin(string $email = 'owner@example.test'): Admin
    {
        return Admin::create([
            'name' => 'Test Admin',
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    /** First validation message flashed for "email" by the last request. */
    private function emailError(): string
    {
        // Re-open the session the way TestResponse does, so the flashed
        // ViewErrorBag is restored from its JSON-serialised form.
        $session = app('session.store');

        if (! $session->isStarted()) {
            $session->start();
        }

        return (string) $session->get('errors')?->first('email');
    }

    public function test_public_image_diagnostic_page_is_removed(): void
    {
        $this->get('/__image-check')->assertNotFound();
    }

    public function test_admin_can_still_log_in(): void
    {
        $admin = $this->makeAdmin();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_login_locks_after_five_wrong_passwords_for_the_same_email(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->from('/admin/login')
                ->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong-password'])
                ->assertRedirect('/admin/login');

            $this->assertSame('Email və ya şifrə yanlışdır.', $this->emailError());
        }

        // While locked, even the correct password is refused.
        $this->from('/admin/login')
            ->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
        $this->assertStringContainsString('Çox sayda uğursuz cəhd', $this->emailError());

        // The lockout expires.
        $this->travel(61)->seconds();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_login_is_limited_per_ip_across_different_emails(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->from('/admin/login')
                ->post('/admin/login', ['email' => "user{$i}@example.test", 'password' => 'x'])
                ->assertRedirect('/admin/login');
        }

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'user99@example.test', 'password' => 'x'])
            ->assertRedirect('/admin/login');

        $this->assertStringContainsString('Çox sayda sorğu', $this->emailError());
    }

    public function test_checkout_endpoint_is_rate_limited_with_a_json_message(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/orders', [])->assertStatus(422);
        }

        $this->postJson('/api/orders', [])
            ->assertStatus(429)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'Çox sayda sorğu göndərildi. Bir az sonra yenidən cəhd edin.');
    }

    public function test_dashboard_never_outputs_customer_input_as_raw_html(): void
    {
        $admin = $this->makeAdmin();

        $tag = '<img src=x onerror=alert(1)>';
        $breakout = '</script><script>alert(1)</script>';

        Order::create([
            'customer_name' => $tag,
            'customer_phone' => "'); alert(1); ('",
            'recipient_name' => $tag,
            'delivery_address' => $tag,
            'delivery_date' => now()->toDateString(),
            'delivery_time' => $tag,
            'card_message' => $breakout,
            'total_price' => 10,
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertDontSee($tag, false)
            ->assertDontSee($breakout, false);
    }

    public function test_database_seeder_creates_no_business_records(): void
    {
        $this->seed();

        foreach (['admins', 'categories', 'products', 'orders', 'order_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_admin_create_command_stores_only_a_password_hash(): void
    {
        $this->artisan('admin:create', ['--name' => 'Owner', '--email' => 'owner@example.test'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', self::PASSWORD)
            ->expectsQuestion('Şifrəni təkrar yazın', self::PASSWORD)
            ->assertSuccessful();

        $admin = Admin::where('email', 'owner@example.test')->firstOrFail();

        $this->assertNotSame(self::PASSWORD, $admin->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
    }

    public function test_admin_create_command_rejects_weak_mismatched_or_duplicate_input(): void
    {
        $this->artisan('admin:create', ['--name' => 'Owner', '--email' => 'owner@example.test'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', 'short1')
            ->expectsQuestion('Şifrəni təkrar yazın', 'short1')
            ->expectsOutputToContain('ən azı 12 simvol')
            ->assertFailed();

        $this->artisan('admin:create', ['--name' => 'Owner', '--email' => 'owner@example.test'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', self::PASSWORD)
            ->expectsQuestion('Şifrəni təkrar yazın', self::PASSWORD . 'x')
            ->expectsOutputToContain('Şifrələr eyni deyil')
            ->assertFailed();

        $this->assertDatabaseCount('admins', 0);

        $this->makeAdmin('taken@example.test');

        $this->artisan('admin:create', ['--name' => 'Other', '--email' => 'taken@example.test', '--role' => 'manager'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', self::PASSWORD)
            ->expectsQuestion('Şifrəni təkrar yazın', self::PASSWORD)
            ->expectsOutputToContain('artıq mövcuddur')
            ->assertFailed();

        $this->assertDatabaseCount('admins', 1);
    }
}
