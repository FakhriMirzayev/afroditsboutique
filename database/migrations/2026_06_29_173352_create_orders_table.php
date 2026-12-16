<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
             $table->id();

        $table->string('customer_name');
        $table->string('customer_phone');

        $table->string('recipient_name');
        $table->string('recipient_phone')->nullable();

        $table->text('delivery_address');

        $table->date('delivery_date');
        $table->string('delivery_time');

        $table->text('card_message')->nullable();

        $table->decimal('total_price', 8, 2);

        $table->enum('status', [
            'pending',
            'confirmed',
            'preparing',
            'delivering',
            'completed',
            'cancelled'
        ])->default('pending');

        $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
