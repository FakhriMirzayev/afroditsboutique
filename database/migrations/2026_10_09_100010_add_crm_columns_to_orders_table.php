<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The checkout already treats the recipient as optional.
        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_name')->nullable()->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('id')
                ->constrained()->restrictOnDelete();
            $table->foreignId('customer_event_id')->nullable()->after('customer_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('occasion_event_type_id')->nullable()->after('customer_event_id')
                ->constrained('event_types')->nullOnDelete();
            $table->string('occasion_relationship', 30)->nullable()->after('occasion_event_type_id');

            // total_price = subtotal + delivery_fee
            $table->decimal('subtotal', 10, 2)->default(0)->after('card_message');
            $table->decimal('delivery_fee', 10, 2)->default(0)->after('subtotal');

            $table->index('status');
            $table->index('created_at');
        });

        // Until now the stored total was the products only, so for existing
        // orders the subtotal equals the total. No-op on a fresh database.
        DB::table('orders')->update(['subtotal' => DB::raw('total_price')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['created_at']);
            $table->dropConstrainedForeignId('occasion_event_type_id');
            $table->dropConstrainedForeignId('customer_event_id');
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['occasion_relationship', 'subtotal', 'delivery_fee']);
        });

        DB::table('orders')->whereNull('recipient_name')->update(['recipient_name' => '']);

        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_name')->nullable(false)->change();
        });
    }
};
