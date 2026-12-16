<?php

namespace Database\Seeders;

use App\Models\EventType;
use Illuminate\Database\Seeder;

/**
 * Fixed lookup values the application itself relies on - not business
 * records. Safe to run any number of times, including in production:
 *
 *   php artisan db:seed --class=ReferenceDataSeeder --force
 *
 * Existing rows are never overwritten, so names an admin edited stay.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $eventTypes = [
            ['key' => 'birthday', 'name' => 'Ad günü', 'is_recurring_default' => true, 'sort_order' => 1],
            ['key' => 'anniversary', 'name' => 'İldönümü', 'is_recurring_default' => true, 'sort_order' => 2],
            ['key' => 'other', 'name' => 'Digər', 'is_recurring_default' => false, 'sort_order' => 3],
        ];

        foreach ($eventTypes as $type) {
            EventType::firstOrCreate(['key' => $type['key']], $type + ['is_active' => true]);
        }
    }
}
