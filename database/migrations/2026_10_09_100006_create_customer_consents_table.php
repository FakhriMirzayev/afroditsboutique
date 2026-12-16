<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Current consent state per purpose x channel. The history and proof
    // live in consent_events.
    public function up(): void
    {
        Schema::create('customer_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 30);
            $table->string('channel', 20);
            $table->string('status', 20);
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'purpose', 'channel']);
            $table->index(['purpose', 'channel', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_consents');
    }
};
