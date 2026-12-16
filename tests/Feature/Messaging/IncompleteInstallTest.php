<?php

namespace Tests\Feature\Messaging;

use App\Enums\AdminRole;
use App\Models\Admin;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * An install whose migrations did not finish (the WhatsApp and campaign
 * tables are missing). The panel must stay usable and say what to run,
 * instead of answering every page with an error.
 */
class IncompleteInstallTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);

        // The state the shop was in: part of the module's tables missing.
        Schema::drop('message_status_events');
        Schema::drop('messages');
        Schema::drop('campaign_runs');
        Schema::drop('campaign_customers');
        Schema::drop('campaigns');
    }

    private function admin(AdminRole $role = AdminRole::Owner): Admin
    {
        return Admin::create([
            'name' => 'Test ' . $role->value,
            'email' => 'owner@example.test',
            'password' => Hash::make('correct-horse-2026'),
            'role' => $role,
        ]);
    }

    public function test_the_dashboard_still_opens_and_names_the_command_to_run(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Bu gün')
            ->assertSee('Verilənlər bazası tam qurulmayıb')
            ->assertSee('php artisan migrate --force');
    }

    public function test_the_storefront_is_unaffected(): void
    {
        $this->get('/')->assertOk();
        $this->get('/cart')->assertOk();
    }
}
