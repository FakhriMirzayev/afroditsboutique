<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Incoming webhook requests from Meta, kept 30 days for troubleshooting.
    public function up(): void
    {
        Schema::create('whatsapp_webhook_calls', function (Blueprint $table) {
            $table->id();
            $table->boolean('signature_valid');
            $table->longText('payload');
            $table->timestamp('processed_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            // A status for a message whose answer was not saved yet: retried.
            $table->boolean('needs_retry')->default(false)->index();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_webhook_calls');
    }
};
