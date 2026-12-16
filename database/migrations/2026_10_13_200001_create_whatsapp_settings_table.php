<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The WhatsApp Cloud API connection (one row, written from the admin panel).
    public function up(): void
    {
        Schema::create('whatsapp_settings', function (Blueprint $table) {
            $table->id();
            // Nothing is sent until an administrator switches this on.
            $table->boolean('is_enabled')->default(false);
            $table->string('phone_number_id', 40)->nullable();
            $table->string('waba_id', 40)->nullable();
            $table->string('app_id', 40)->nullable();
            // Encrypted with APP_KEY; never sent to the browser.
            $table->text('access_token')->nullable();
            $table->text('app_secret')->nullable();
            $table->text('verify_token')->nullable();
            $table->string('api_version', 10)->nullable();
            // Read from Meta by the connection check.
            $table->string('display_phone_number', 32)->nullable();
            $table->string('verified_name', 150)->nullable();
            $table->string('quality_rating', 20)->nullable();
            $table->unsignedSmallInteger('rate_per_minute');
            $table->unsignedInteger('daily_limit');
            $table->unsignedTinyInteger('marketing_gap_days');
            $table->json('test_numbers')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->string('last_check_error', 500)->nullable();
            // Set when Meta rejects the account or token: sending stops.
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 500)->nullable();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_settings');
    }
};
