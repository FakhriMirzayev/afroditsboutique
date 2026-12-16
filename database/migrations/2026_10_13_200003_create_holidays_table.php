<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Holidays the shop runs campaigns for. Added by an admin; none are seeded.
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // fixed: same month/day every year; variable: date entered per year.
            $table->string('date_type', 10);
            $table->unsignedTinyInteger('month')->nullable();
            $table->unsignedTinyInteger('day')->nullable();
            $table->boolean('is_active');
            $table->string('note', 255)->nullable();
            // Set when added from the suggestion list (never suggested twice).
            $table->string('suggestion_key', 30)->nullable()->unique();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
