<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /*
     | Deleting a product used to delete its order lines (cascade), silently
     | rewriting order history. Order lines now keep a snapshot of the product
     | name and survive with product_id = NULL.
     |
     | Every step checks the current state first, so the migration can be
     | re-run safely if MySQL stopped half way (DDL is not transactional).
     */
    public function up(): void
    {
        if ($this->productForeignKey() !== null) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
            });
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
        });

        if (! Schema::hasColumn('order_items', 'product_name')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('product_name', 255)->default('')->after('product_id');
            });
        }

        if ($this->productForeignKey() === null) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            });
        }

        // Snapshot the current names of existing lines (no-op on a fresh database).
        DB::table('order_items')->where('product_name', '')->update([
            'product_name' => DB::raw(
                "COALESCE((SELECT products.name FROM products WHERE products.id = order_items.product_id), '')"
            ),
        ]);
    }

    public function down(): void
    {
        if (DB::table('order_items')->whereNull('product_id')->exists()) {
            throw new RuntimeException(
                'Some order lines belong to deleted products (product_id is NULL); '
                . 'the old NOT NULL + cascade schema cannot hold them. Roll forward instead.'
            );
        }

        if ($this->productForeignKey() !== null) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
            });
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('product_name');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable(false)->change();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
    }

    private function productForeignKey(): ?array
    {
        foreach (Schema::getForeignKeys('order_items') as $foreignKey) {
            if ($foreignKey['columns'] === ['product_id']) {
                return $foreignKey;
            }
        }

        return null;
    }
};
