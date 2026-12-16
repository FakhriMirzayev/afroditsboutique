<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     | One row per WhatsApp message to one recipient - reminders, campaign
     | messages and test messages alike. idempotency_key makes a second row
     | for the same purpose impossible (run:{run}:customer:{customer},
     | event:{event}:{date}); provider_message_id is Meta's wamid.
     */
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            // marketing | event_reminders (the consent the message needs).
            $table->string('purpose', 30);
            $table->foreignId('campaign_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('message_template_id')->nullable()->constrained()->nullOnDelete();
            // Only what is sent is kept: the number and the template parameters.
            $table->string('to_e164', 16);
            $table->json('payload');
            $table->text('rendered_body')->nullable();
            $table->string('status', 20);
            $table->string('skip_reason', 40)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('provider_message_id', 128)->nullable()->unique();
            // Meta's real answer to the send request.
            $table->json('provider_response')->nullable();
            $table->string('error_code', 20)->nullable();
            $table->string('error_group', 20)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->boolean('is_test')->default(false);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['campaign_run_id', 'status']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['purpose', 'sent_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
