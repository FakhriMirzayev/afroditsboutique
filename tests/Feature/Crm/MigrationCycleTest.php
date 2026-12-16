<?php

namespace Tests\Feature\Crm;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The CRM and messaging migrations can be rolled back and applied again cleanly. */
class MigrationCycleTest extends TestCase
{
    /** The welcome discount on the orders table. */
    private const STOREFRONT_MIGRATIONS = 1;

    private const MESSAGING_MIGRATIONS = 11;

    private const CRM_MIGRATIONS = 12;

    private const MESSAGING_TABLES = [
        'whatsapp_settings',
        'message_templates',
        'holidays',
        'holiday_dates',
        'campaigns',
        'campaign_customers',
        'campaign_runs',
        'reminder_rules',
        'messages',
        'message_status_events',
        'whatsapp_webhook_calls',
    ];

    public function test_migrate_rollback_migrate(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->assertTrue(Schema::hasTable('customers'));
        $this->assertTrue(Schema::hasColumn('orders', 'customer_id'));
        $this->assertTrue(Schema::hasColumn('order_items', 'product_name'));

        foreach (self::MESSAGING_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        $this->assertTrue(Schema::hasColumn('orders', 'discount_amount'));

        // The storefront extras roll back on their own.
        Artisan::call('migrate:rollback', ['--step' => self::STOREFRONT_MIGRATIONS, '--force' => true]);
        $this->assertFalse(Schema::hasColumn('orders', 'discount_amount'));
        $this->assertTrue(Schema::hasTable('messages'));

        // The messaging module rolls back on its own and leaves the CRM intact.
        Artisan::call('migrate:rollback', ['--step' => self::MESSAGING_MIGRATIONS, '--force' => true]);

        foreach (self::MESSAGING_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }

        $this->assertTrue(Schema::hasTable('customers'));
        $this->assertTrue(Schema::hasTable('audit_logs'));

        Artisan::call('migrate:rollback', ['--step' => self::CRM_MIGRATIONS, '--force' => true]);
        $this->assertFalse(Schema::hasTable('customers'));
        $this->assertFalse(Schema::hasTable('audit_logs'));
        $this->assertFalse(Schema::hasColumn('orders', 'customer_id'));
        $this->assertFalse(Schema::hasColumn('order_items', 'product_name'));
        $this->assertFalse(Schema::hasColumn('admins', 'role'));
        $this->assertTrue(Schema::hasTable('orders'));

        Artisan::call('migrate', ['--force' => true]);
        $this->assertTrue(Schema::hasTable('customer_events'));
        $this->assertTrue(Schema::hasColumn('products', 'deleted_at'));

        foreach (self::MESSAGING_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        $this->assertTrue(Schema::hasColumn('orders', 'discount_amount'));
    }

    public function test_migrations_create_no_rows(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);

        foreach (self::MESSAGING_TABLES as $table) {
            $this->assertSame(0, \Illuminate\Support\Facades\DB::table($table)->count(), $table);
        }
    }
}
