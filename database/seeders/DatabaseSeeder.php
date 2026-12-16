<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Afrodit's Bouquet starts from a clean database: `php artisan db:seed`
     * never inserts products, categories, customers, orders or any other
     * business record. It only adds fixed reference data (the special-day
     * types the checkout and CRM rely on). Categories and products are
     * created by the admin in the panel; the first admin account with:
     *
     *   php artisan admin:create --role=owner
     */
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);
    }
}
