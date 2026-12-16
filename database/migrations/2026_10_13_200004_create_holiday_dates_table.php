<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The date of a moving holiday (Novruz, Ramazan, Qurban) in a given year.
    public function up(): void
    {
        Schema::create('holiday_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holiday_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->date('date');
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['holiday_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_dates');
    }
};
