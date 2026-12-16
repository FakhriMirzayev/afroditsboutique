<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            // Identity: the normalised mobile number, e.g. +994501234567.
            // An anonymised customer gets "anon-<id>" instead.
            $table->string('phone_e164', 32)->unique();

            $table->string('full_name', 200);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email', 191)->nullable()->index();
            // NULL = WhatsApp is on the same number as phone_e164.
            $table->string('whatsapp_e164', 16)->nullable();
            $table->text('address')->nullable();
            $table->string('preferred_channel', 20)->default('whatsapp');
            $table->string('status', 20)->default('active')->index();
            $table->string('source', 20);

            // Cached statistics, always recalculated from `orders`.
            $table->unsignedInteger('orders_count')->default(0)->index();
            $table->unsignedInteger('completed_orders_count')->default(0);
            $table->decimal('total_spent', 12, 2)->default(0)->index();
            $table->timestamp('first_order_at')->nullable();
            $table->timestamp('last_order_at')->nullable()->index();

            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
