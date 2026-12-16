<?php

namespace Tests\Feature\Crm;

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-2026';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    private function admin(AdminRole $role, bool $active = true, ?string $email = null): Admin
    {
        return Admin::create([
            'name' => ucfirst($role->value),
            'email' => $email ?? $role->value . '@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    public function test_each_role_gets_exactly_its_permissions(): void
    {
        foreach (AdminRole::cases() as $role) {
            $admin = $this->admin($role);
            $granted = config('permissions.roles.' . $role->value);

            foreach (config('permissions.permissions') as $permission) {
                $expected = $role === AdminRole::Owner || in_array($permission, $granted, true);

                $this->assertSame(
                    $expected,
                    Gate::forUser($admin)->allows($permission),
                    "{$role->value} / {$permission}"
                );
            }
        }
    }

    public function test_a_receptionist_cannot_send_campaigns_export_or_change_products(): void
    {
        $receptionist = $this->admin(AdminRole::Receptionist);

        foreach (['send_campaigns', 'export_customers', 'manage_products', 'manage_admins'] as $permission) {
            $this->assertTrue(Gate::forUser($receptionist)->denies($permission), $permission);
        }

        $this->actingAs($receptionist, 'admin')
            ->postJson('/admin/products', [])
            ->assertForbidden();

        $this->actingAs($receptionist, 'admin')
            ->get('/admin/categories/create')
            ->assertForbidden();

        // Viewing is allowed.
        $this->actingAs($receptionist, 'admin')->get('/admin/dashboard')->assertOk();
        $this->actingAs($receptionist, 'admin')->get('/admin/orders')->assertOk();
    }

    public function test_a_manager_may_change_products(): void
    {
        $this->actingAs($this->admin(AdminRole::Manager), 'admin')
            ->postJson('/admin/products', [])
            ->assertStatus(422);
    }

    public function test_an_inactive_admin_cannot_log_in(): void
    {
        $this->admin(AdminRole::Owner, active: false);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'owner@example.test', 'password' => self::PASSWORD])
            ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login_failed']);
    }

    public function test_a_login_is_recorded(): void
    {
        $admin = $this->admin(AdminRole::Manager);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login', 'actor_type' => 'admin', 'actor_id' => $admin->id]);
    }

    public function test_an_admin_deactivated_while_signed_in_is_signed_out(): void
    {
        $admin = $this->admin(AdminRole::Admin);

        $this->actingAs($admin, 'admin')->get('/admin/dashboard')->assertOk();

        $admin->update(['is_active' => false]);

        $this->actingAs($admin->fresh(), 'admin')
            ->get('/admin/dashboard')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_the_last_owner_cannot_be_demoted(): void
    {
        $owner = $this->admin(AdminRole::Owner);

        $this->artisan('admin:set-role', ['email' => $owner->email, 'role' => 'admin'])
            ->expectsOutputToContain('yeganə aktiv sahibkar')
            ->assertFailed();

        $this->assertSame(AdminRole::Owner, $owner->fresh()->role);

        $this->admin(AdminRole::Owner, email: 'second@example.test');

        $this->artisan('admin:set-role', ['email' => $owner->email, 'role' => 'admin'])
            ->assertSuccessful();

        $this->assertSame(AdminRole::Admin, $owner->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.role_changed', 'subject_id' => $owner->id]);
    }

    public function test_admin_create_makes_the_first_account_the_owner(): void
    {
        $this->artisan('admin:create', ['--name' => 'Sahib', '--email' => 'first@example.test'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', self::PASSWORD)
            ->expectsQuestion('Şifrəni təkrar yazın', self::PASSWORD)
            ->assertSuccessful();

        $this->assertSame(AdminRole::Owner, Admin::where('email', 'first@example.test')->value('role'));

        $this->artisan('admin:create', ['--name' => 'Operator', '--email' => 'op@example.test', '--role' => 'receptionist'])
            ->expectsQuestion('Şifrə (ən azı 12 simvol, hərf və rəqəm)', self::PASSWORD)
            ->expectsQuestion('Şifrəni təkrar yazın', self::PASSWORD)
            ->assertSuccessful();

        $this->assertSame(AdminRole::Receptionist, Admin::where('email', 'op@example.test')->value('role'));
    }
}
