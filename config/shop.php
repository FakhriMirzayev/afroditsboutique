<?php

/*
|--------------------------------------------------------------------------
| Shop defaults
|--------------------------------------------------------------------------
|
| Fallback values for the `settings` table: a value saved in the admin panel
| (Admin → Parametrlər) always wins over the one here. Business details
| (phone, WhatsApp, Instagram, address, working hours, delivery terms) are
| intentionally empty until the owner provides them - nothing here is
| invented, and the storefront hides whatever is empty.
|
*/

return [

    'name' => "Afrodit's Bouquet",

    'phone' => null,
    'whatsapp' => null,
    'instagram' => null,
    'address' => null,
    'working_hours' => null,

    // One line shown in the bar above the header (e.g. a holiday notice).
    'announcement' => null,

    /*
     | Welcome discount for a customer's first order. Off until the owner
     | switches it on in Admin → Parametrlər; the server decides who gets
     | it from the order history of the phone number.
     */
    'first_order' => [
        'enabled' => false,
        'percent' => null,
        'min_total' => null,
    ],

    'delivery' => [
        // Fee in AZN added to an order; null = no fee is charged by the server.
        'fee' => null,
        // Orders whose products cost at least this much get free delivery.
        'free_threshold' => null,
        // Delivery terms shown on product pages and at checkout.
        'note' => null,
        // Delivery time windows offered at checkout; empty = free text field.
        'time_slots' => [],
    ],

];
