<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The first-order discount as it was given:
     * total_price = subtotal - discount_amount + delivery_fee.
     * The percentage is kept with the order, so a later change of the
     * setting never rewrites what the customer was charged.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount_amount', 10, 2)->default(0)->after('subtotal');
            $table->unsignedTinyInteger('discount_percent')->nullable()->after('discount_amount');
            $table->string('discount_reason', 30)->nullable()->after('discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['discount_amount', 'discount_percent', 'discount_reason']);
        });
    }
};
