<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A customer's special day. Stored as month + day (+ year only for a
    // one-off event); the next date is computed into next_occurrence_on.
    public function up(): void
    {
        Schema::create('customer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_type_id')->constrained()->restrictOnDelete();
            $table->string('recipient_name', 150)->nullable();
            $table->string('relationship', 30)->nullable();
            $table->unsignedTinyInteger('event_month');
            $table->unsignedTinyInteger('event_day');
            $table->unsignedSmallInteger('event_year')->nullable();
            $table->boolean('is_recurring')->default(true);
            $table->date('next_occurrence_on')->nullable()->index();
            $table->boolean('reminder_enabled')->default(false);
            $table->boolean('marketing_enabled')->default(false)->index();
            $table->string('source', 20);
            $table->foreignId('source_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->string('archive_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['reminder_enabled', 'archived_at', 'next_occurrence_on'],
                'customer_events_reminder_lookup_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_events');
    }
};
