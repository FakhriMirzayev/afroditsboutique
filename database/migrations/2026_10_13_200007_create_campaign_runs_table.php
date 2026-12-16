<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One yearly execution of a campaign. The unique key allows a campaign to
    // run only once for a given holiday date.
    public function up(): void
    {
        Schema::create('campaign_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            // The holiday's calendar date (Baku).
            $table->date('holiday_date');
            /*
             | Both moments are always written by the planner. They are
             | nullable so the table is created the same way everywhere:
             | on a server with explicit_defaults_for_timestamp = 0
             | (MariaDB, MySQL 5.7, most shared hosting) a second TIMESTAMP
             | NOT NULL column without a default is given a zero default,
             | which strict mode then refuses - the migration would stop
             | with "Invalid default value for 'deadline_at'".
             */
            $table->timestamp('scheduled_at')->nullable();
            // End of the holiday day (Baku): nothing is sent after it.
            $table->timestamp('deadline_at')->nullable();
            $table->string('status', 20);
            // The template exactly as it was when the run started.
            $table->json('template_snapshot')->nullable();
            // The campaign image uploaded to WhatsApp once for all messages.
            $table->string('media_id', 100)->nullable();
            $table->timestamp('media_uploaded_at')->nullable();
            $table->unsignedInteger('eligible_count')->nullable();
            // Message results by status, refreshed while the run is in progress.
            $table->json('counts')->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('pause_reason', 30)->nullable();
            $table->string('pause_detail', 500)->nullable();
            $table->foreignId('paused_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 30)->nullable();
            $table->foreignId('cancelled_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'holiday_date']);
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_runs');
    }
};
