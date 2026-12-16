<?php

namespace Tests\Feature\Crm;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ConsentEvent;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\CustomerNote;
use App\Models\EventType;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The CRM screens in the admin panel. Every record exists only in the
 * in-memory test database for the duration of one test.
 */
class CrmScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Asia/Baku'));
        $this->seed(ReferenceDataSeeder::class);
    }

    private function admin(AdminRole $role = AdminRole::Owner, string $email = 'owner@example.test'): Admin
    {
        return Admin::create([
            'name' => 'Test ' . $role->value,
            'email' => $email,
            'password' => Hash::make('correct-horse-2026'),
            'role' => $role,
        ]);
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::create(array_merge([
            'phone_e164' => '+994501234567',
            'full_name' => 'Aysel Məmmədova',
            'source' => 'admin',
        ], $attributes));
    }

    public function test_a_customer_can_be_added_and_the_same_number_cannot_be_added_twice(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner, 'admin')
            ->post('/admin/customers', [
                'full_name' => 'Nigar Əliyeva',
                'phone' => '055 765 43 21',
                'preferred_channel' => 'whatsapp',
            ])
            ->assertRedirect();

        $customer = Customer::sole();
        $this->assertSame('+994557654321', $customer->phone_e164);
        $this->assertSame($owner->id, $customer->created_by_admin_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.created', 'customer_id' => $customer->id]);

        $this->actingAs($owner, 'admin')
            ->from('/admin/customers/create')
            ->post('/admin/customers', [
                'full_name' => 'Başqa ad',
                'phone' => '+994 55 765 43 21',
                'preferred_channel' => 'whatsapp',
            ])
            ->assertRedirect('/admin/customers/create')
            ->assertSessionHasErrors('phone');

        $this->assertSame(1, Customer::count());
    }

    public function test_customer_list_search_and_profile(): void
    {
        $owner = $this->admin();
        $aysel = $this->customer();
        $this->customer(['phone_e164' => '+994709998877', 'full_name' => 'Rəşad Quliyev']);

        $this->actingAs($owner, 'admin')
            ->get('/admin/customers?q=Aysel')
            ->assertOk()
            ->assertSee('Aysel Məmmədova')
            ->assertDontSee('Rəşad Quliyev');

        $this->actingAs($owner, 'admin')
            ->get('/admin/customers?q=0709998877')
            ->assertOk()
            ->assertSee('Rəşad Quliyev');

        $this->actingAs($owner, 'admin')
            ->get("/admin/customers/{$aysel->id}")
            ->assertOk()
            ->assertSee('Aysel Məmmədova')
            ->assertSee('+994 50 123 45 67')
            ->assertSee('WhatsApp razılıqları');
    }

    public function test_editing_a_customer_is_audited(): void
    {
        $owner = $this->admin();
        $customer = $this->customer();

        $this->actingAs($owner, 'admin')
            ->put("/admin/customers/{$customer->id}", [
                'full_name' => 'Aysel Həsənova',
                'phone' => '+994501234567',
                'email' => 'aysel@example.test',
                'preferred_channel' => 'whatsapp',
                'status' => 'blocked',
            ])
            ->assertRedirect("/admin/customers/{$customer->id}");

        $customer->refresh();
        $this->assertSame('Aysel Həsənova', $customer->full_name);
        $this->assertSame('blocked', $customer->status->value);

        $log = AuditLog::where('action', 'customer.updated')->sole();
        $this->assertSame('Aysel Məmmədova', $log->changes['full_name']['from']);
    }

    public function test_notes_can_be_added_and_only_their_author_or_an_administrator_removes_them(): void
    {
        $owner = $this->admin();
        $receptionist = $this->admin(AdminRole::Receptionist, 'op@example.test');
        $other = $this->admin(AdminRole::Receptionist, 'op2@example.test');
        $customer = $this->customer();

        $this->actingAs($receptionist, 'admin')
            ->post("/admin/customers/{$customer->id}/notes", ['body' => 'Ağ gülləri sevir'])
            ->assertRedirect();

        $note = CustomerNote::sole();
        $this->assertSame($receptionist->id, $note->admin_id);

        $this->actingAs($other, 'admin')
            ->delete("/admin/customers/{$customer->id}/notes/{$note->id}")
            ->assertForbidden();

        $this->actingAs($owner, 'admin')
            ->delete("/admin/customers/{$customer->id}/notes/{$note->id}")
            ->assertRedirect();

        $this->assertSame(0, CustomerNote::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'note.deleted', 'customer_id' => $customer->id]);
    }

    public function test_a_note_of_another_customer_is_not_reachable(): void
    {
        $owner = $this->admin();
        $first = $this->customer();
        $second = $this->customer(['phone_e164' => '+994709998877']);
        $note = $first->notes()->create(['admin_id' => $owner->id, 'body' => 'Qeyd']);

        $this->actingAs($owner, 'admin')
            ->delete("/admin/customers/{$second->id}/notes/{$note->id}")
            ->assertNotFound();
    }

    public function test_an_admin_recorded_consent_needs_a_note_and_keeps_it_as_proof(): void
    {
        $owner = $this->admin();
        $customer = $this->customer();

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/consents", ['purpose' => 'marketing', 'action' => 'grant'])
            ->assertSessionHasErrors('note');

        $this->assertFalse($customer->fresh()->hasConsent(\App\Enums\ConsentPurpose::Marketing, \App\Enums\Channel::WhatsApp));

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/consents", [
                'purpose' => 'marketing',
                'action' => 'grant',
                'note' => 'Telefonla razılıq verdi',
            ])
            ->assertRedirect();

        $this->assertTrue($customer->fresh()->hasConsent(\App\Enums\ConsentPurpose::Marketing, \App\Enums\Channel::WhatsApp));

        $proof = ConsentEvent::sole();
        $this->assertSame('Telefonla razılıq verdi', $proof->wording);
        $this->assertSame('admin', $proof->source->value);
        $this->assertSame($owner->id, $proof->admin_id);

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/consents", ['purpose' => 'marketing', 'action' => 'revoke'])
            ->assertRedirect();

        $this->assertFalse($customer->fresh()->hasConsent(\App\Enums\ConsentPurpose::Marketing, \App\Enums\Channel::WhatsApp));
        $this->assertSame(2, ConsentEvent::count());
    }

    public function test_special_days_can_be_added_verified_archived_and_restored(): void
    {
        $owner = $this->admin();
        $customer = $this->customer();
        $birthday = EventType::where('key', 'birthday')->firstOrFail();

        $this->actingAs($owner, 'admin')
            ->get("/admin/customers/{$customer->id}/events/create")
            ->assertOk();

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/events", [
                'event_type_id' => $birthday->id,
                'recipient_name' => 'Ana',
                'relationship' => 'mother',
                'event_day' => 25,
                'event_month' => 10,
                'is_recurring' => '1',
                'reminder_enabled' => '1',
            ])
            ->assertRedirect();

        $event = CustomerEvent::sole();
        $this->assertSame('2026-10-25', (string) $event->next_occurrence_on);
        $this->assertNotNull($event->verified_at);

        // 30 February does not exist.
        $this->actingAs($owner, 'admin')
            ->put("/admin/customers/{$customer->id}/events/{$event->id}", [
                'event_type_id' => $birthday->id,
                'event_day' => 30,
                'event_month' => 2,
                'is_recurring' => '1',
            ])
            ->assertSessionHasErrors('event_day');

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/events/{$event->id}/archive", ['reason' => 'Səhv tarix'])
            ->assertRedirect();
        $this->assertNotNull($event->fresh()->archived_at);

        $this->actingAs($owner, 'admin')->get('/admin/events')->assertOk()->assertDontSee('Ana');

        $this->actingAs($owner, 'admin')
            ->post("/admin/customers/{$customer->id}/events/{$event->id}/restore")
            ->assertRedirect();
        $this->assertNull($event->fresh()->archived_at);

        $this->actingAs($owner, 'admin')
            ->get('/admin/events?days=7')
            ->assertOk()
            ->assertSee('Ana')
            ->assertSee('Razılıq yoxdur')
            // No WhatsApp shortcut without the customer's reminder consent.
            ->assertDontSee('wa.me', false);
    }

    public function test_an_event_of_another_customer_is_not_reachable(): void
    {
        $owner = $this->admin();
        $first = $this->customer();
        $second = $this->customer(['phone_e164' => '+994709998877']);
        $event = CustomerEvent::create([
            'customer_id' => $first->id,
            'event_type_id' => EventType::where('key', 'birthday')->value('id'),
            'event_month' => 5,
            'event_day' => 1,
            'is_recurring' => true,
            'source' => 'admin',
        ]);

        $this->actingAs($owner, 'admin')
            ->get("/admin/customers/{$second->id}/events/{$event->id}/edit")
            ->assertNotFound();
    }

    public function test_crm_pages_follow_the_role_permissions(): void
    {
        $receptionist = $this->admin(AdminRole::Receptionist, 'op@example.test');
        $customer = $this->customer();

        $this->actingAs($receptionist, 'admin')->get('/admin/customers')->assertOk();
        $this->actingAs($receptionist, 'admin')->get("/admin/customers/{$customer->id}")->assertOk();
        $this->actingAs($receptionist, 'admin')->get('/admin/events')->assertOk();
        $this->actingAs($receptionist, 'admin')->get('/admin/settings')->assertForbidden();
        $this->actingAs($receptionist, 'admin')->put('/admin/settings', [])->assertForbidden();
    }

    public function test_a_category_with_products_cannot_be_deleted(): void
    {
        $owner = $this->admin();
        $category = Category::create(['name' => 'Buketlər', 'slug' => 'buketler']);
        Product::create([
            'category_id' => $category->id,
            'name' => 'Test buket',
            'slug' => 'test-buket',
            'price' => 10,
            'image' => 'products/none.webp',
            'stock' => 1,
        ]);

        $this->actingAs($owner, 'admin')
            ->deleteJson("/admin/categories/{$category->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertModelExists($category);
        $this->assertSame(1, Product::count());

        $empty = Category::create(['name' => 'Boş', 'slug' => 'bos']);

        $this->actingAs($owner, 'admin')
            ->deleteJson("/admin/categories/{$empty->id}")
            ->assertOk();

        $this->assertModelMissing($empty);
    }

    public function test_category_names_are_unique_and_renaming_keeps_the_link(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner, 'admin')->post('/admin/categories', ['name' => 'Gül qutuları'])->assertRedirect();
        $category = Category::sole();
        $this->assertSame('gul-qutulari', $category->slug);

        $this->actingAs($owner, 'admin')
            ->post('/admin/categories', ['name' => 'Gül qutuları'])
            ->assertSessionHasErrors('name');

        $this->actingAs($owner, 'admin')->put("/admin/categories/{$category->id}", ['name' => 'Qutuda güllər'])->assertRedirect();
        $this->assertSame('gul-qutulari', $category->fresh()->slug);
        $this->assertSame('Qutuda güllər', $category->fresh()->name);
    }
}
