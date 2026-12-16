<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When and with which template a customer is reminded of a special day.
    public function up(): void
    {
        Schema::create('reminder_rules', function (Blueprint $table) {
            $table->id();
            // NULL = every special-day type without a rule of its own.
            $table->foreignId('event_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('days_before');
            // HH:MM, Baku time.
            $table->string('send_time', 5);
            $table->foreignId('message_template_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_rules');
    }
};
