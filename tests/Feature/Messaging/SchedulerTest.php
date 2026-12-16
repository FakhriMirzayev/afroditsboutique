<?php

namespace Tests\Feature\Messaging;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One cron line (`schedule:run` every minute) has to carry the whole
 * module: planning, starting runs, handing messages to the queue and
 * working the queue for less than a minute - no permanent worker.
 */
class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> task name => cron expression */
    private function tasks(): array
    {
        $tasks = [];

        foreach (app(Schedule::class)->events() as $event) {
            $tasks[(string) $event->description] = $event->expression;
        }

        return $tasks;
    }

    public function test_every_step_of_the_module_is_scheduled(): void
    {
        $tasks = $this->tasks();

        $this->assertSame('*/10 * * * *', $tasks['campaigns:plan'] ?? null);
        $this->assertSame('* * * * *', $tasks['campaigns:launch-due'] ?? null);
        $this->assertSame('* * * * *', $tasks['messages:dispatch'] ?? null);
        $this->assertSame('* * * * *', $tasks['queue:work'] ?? null);
        $this->assertSame('*/5 * * * *', $tasks['messages:expire'] ?? null);
        $this->assertSame('*/30 * * * *', $tasks['reminders:plan'] ?? null);

        // The CRM tasks of the earlier release are still there.
        $this->assertArrayHasKey('crm:refresh-event-occurrences', $tasks);
        $this->assertArrayHasKey('crm:recalculate-customer-stats', $tasks);
        $this->assertArrayHasKey('model:prune', $tasks);
        $this->assertArrayHasKey('scheduler-heartbeat', $tasks);
    }

    public function test_no_task_overlaps_with_itself(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            if (in_array((string) $event->description, ['scheduler-heartbeat', 'queue:prune-failed'], true)) {
                continue;
            }

            $this->assertTrue(
                $event->withoutOverlapping,
                (string) $event->description . ' tapşırığı özü ilə üst-üstə düşə bilər',
            );
        }
    }

    public function test_the_seeders_create_nothing_but_the_special_day_types(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach ([
            'customers', 'orders', 'products', 'categories', 'messages', 'campaigns',
            'campaign_runs', 'holidays', 'message_templates', 'reminder_rules',
            'whatsapp_settings', 'admins',
        ] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table . ' cədvəlinə seeder sətir yazdı');
        }

        $this->assertSame(3, DB::table('event_types')->count());
    }
}
