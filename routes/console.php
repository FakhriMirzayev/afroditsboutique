<?php

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\WhatsAppWebhookCall;
use App\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| On the hosting a single cron line runs the scheduler every minute:
|   * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
|
| Every task runs inside that one PHP process (Schedule::call + Artisan::call):
| no background processes, no exec/proc_open, no permanent queue worker.
| Times below are Baku time. Within a minute the tasks run in this order;
| the queue worker comes last and stops after at most 50 seconds.
|
*/

$crmTimezone = config('crm.timezone', 'Asia/Baku');

$task = fn (string $command, array $parameters = []) => fn () => Artisan::call($command, $parameters);

// "Last cron" time for the admin panel's warning.
Schedule::call(fn () => SchedulerHeartbeat::beat())
    ->name('scheduler-heartbeat')
    ->everyMinute();

// Move events whose date has passed on to their next occurrence.
Schedule::call($task('crm:refresh-event-occurrences'))
    ->name('crm:refresh-event-occurrences')
    ->dailyAt('00:05')
    ->timezone($crmTimezone)
    ->withoutOverlapping(60);

// Safety net: rebuild every customer's order statistics from the orders table.
Schedule::call($task('crm:recalculate-customer-stats'))
    ->name('crm:recalculate-customer-stats')
    ->dailyAt('03:00')
    ->timezone($crmTimezone)
    ->withoutOverlapping(60);

// Remove audit entries, messages and webhook logs past their retention.
Schedule::call($task('model:prune', ['--model' => [AuditLog::class, Message::class, WhatsAppWebhookCall::class]]))
    ->name('model:prune')
    ->dailyAt('04:00')
    ->timezone($crmTimezone)
    ->withoutOverlapping(60);

Schedule::call($task('queue:prune-failed', ['--hours' => (int) config('messaging.retention.failed_jobs_hours', 720)]))
    ->name('queue:prune-failed')
    ->dailyAt('04:30')
    ->timezone($crmTimezone);

/*
| WhatsApp: personal-day reminders and holiday campaigns
*/

// Runs for active campaigns (one per campaign per holiday date).
Schedule::call($task('campaigns:plan'))
    ->name('campaigns:plan')
    ->everyTenMinutes()
    ->withoutOverlapping(10);

// Reminders due within the next 24 hours.
Schedule::call($task('reminders:plan'))
    ->name('reminders:plan')
    ->everyThirtyMinutes()
    ->withoutOverlapping(30);

// Expired / stuck messages, late webhook statuses.
Schedule::call($task('messages:expire'))
    ->name('messages:expire')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Start runs whose time has come.
Schedule::call($task('campaigns:launch-due'))
    ->name('campaigns:launch-due')
    ->everyMinute()
    ->withoutOverlapping(5);

// Hand due messages to the queue within the per-minute and 24-hour limits.
Schedule::call($task('messages:dispatch'))
    ->name('messages:dispatch')
    ->everyMinute()
    ->withoutOverlapping(5);

// Work the database queue for at most 50 seconds, then stop.
Schedule::call($task('queue:work', [
    'connection' => 'database',
    '--stop-when-empty' => true,
    '--max-time' => 50,
    '--memory' => 128,
    '--tries' => 1,
    '--timeout' => 45,
    '--sleep' => 1,
]))
    ->name('queue:work')
    ->everyMinute()
    ->withoutOverlapping(5);
