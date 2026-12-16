<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Admin → Parametrlər. Records live only in the in-memory test database. */
class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function admin(AdminRole $role): Admin
    {
        return Admin::create([
            'name' => 'Test',
            'email' => $role->value . '@example.test',
            'password' => Hash::make('correct-horse-2026'),
            'role' => $role,
        ]);
    }

    public function test_the_owner_saves_shop_details_and_they_reach_the_storefront(): void
    {
        $owner = $this->admin(AdminRole::Owner);

        $this->actingAs($owner, 'admin')->get('/admin/settings')->assertOk()->assertSee('Parametrlər');

        $this->actingAs($owner, 'admin')
            ->put('/admin/settings', [
                'phone' => '+994 12 555 55 55',
                'whatsapp' => '050 123 45 67',
                'instagram' => '@afrodits.bouquet',
                'address' => 'Test ünvanı 1',
                'working_hours' => "Hər gün\n10:00–20:00",
                'announcement' => '',
                'delivery_fee' => '7.5',
                'delivery_free_threshold' => '',
                'delivery_time_slots' => "10:00–13:00\n\n13:00–16:00\n10:00–13:00",
                'delivery_note' => 'Şərtlər mətni',
            ])
            ->assertRedirect('/admin/settings');

        $this->assertSame('+994 12 555 55 55', Setting::get('phone'));
        $this->assertSame("Hər gün\n10:00–20:00", Setting::get('working_hours'));
        $this->assertEquals(7.5, Setting::get('delivery.fee'));
        $this->assertNull(Setting::get('delivery.free_threshold'));
        $this->assertSame(['10:00–13:00', '13:00–16:00'], Setting::get('delivery.time_slots'));

        $log = AuditLog::where('action', 'settings.updated')->sole();
        $this->assertArrayHasKey('phone', $log->changes);
        $this->assertSame($owner->id, $log->actor_id);

        $this->get('/')
            ->assertOk()
            ->assertSee('tel:+994125555555', false)
            ->assertSee('https://wa.me/994501234567', false);
    }

    public function test_saving_without_changes_writes_nothing(): void
    {
        $owner = $this->admin(AdminRole::Owner);

        $this->actingAs($owner, 'admin')->put('/admin/settings', [])->assertRedirect('/admin/settings');

        $this->assertSame(0, Setting::count());
        $this->assertSame(0, AuditLog::where('action', 'settings.updated')->count());
    }

    public function test_invalid_values_are_rejected(): void
    {
        $owner = $this->admin(AdminRole::Owner);

        $this->actingAs($owner, 'admin')
            ->from('/admin/settings')
            ->put('/admin/settings', [
                'phone' => '123',
                'instagram' => 'bad handle!',
                'delivery_fee' => '-5',
            ])
            ->assertSessionHasErrors(['phone', 'instagram', 'delivery_fee']);

        $this->assertSame(0, Setting::count());
    }

    public function test_only_roles_with_manage_settings_can_change_them(): void
    {
        $manager = $this->admin(AdminRole::Manager);

        $this->actingAs($manager, 'admin')->get('/admin/settings')->assertForbidden();
        $this->actingAs($manager, 'admin')->put('/admin/settings', ['phone' => '+994501234567'])->assertForbidden();

        $this->assertSame(0, Setting::count());
    }
}
