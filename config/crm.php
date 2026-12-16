<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business calendar
    |--------------------------------------------------------------------------
    |
    | Timestamps stay in UTC (config/app.php). Every business date - "today",
    | an event's next occurrence, how many days are left - is computed in this
    | IANA zone through App\Support\BusinessClock, never with a fixed +4 offset.
    |
    */

    'timezone' => env('CRM_TIMEZONE', 'Asia/Baku'),

    /*
    |--------------------------------------------------------------------------
    | Phone numbers
    |--------------------------------------------------------------------------
    |
    | Customers are identified by their normalised mobile number (+994XXXXXXXXX).
    | These are the operator prefixes accepted at checkout and in the CRM. The
    | list matches the previous checkout rule; 10 (Azercell) and 60 (Naxtel)
    | can be added here once confirmed.
    |
    */

    'phone' => [
        'mobile_prefixes' => ['50', '51', '55', '70', '77', '99'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Consent wording
    |--------------------------------------------------------------------------
    |
    | The exact sentence shown next to each consent checkbox. The text and its
    | version are stored with every consent as proof (consent_events), so a
    | change of wording must also change the version.
    |
    */

    'consent_wording' => [

        'event_reminders' => [
            'version' => '2026-10-09',
            'text' => "Növbəti illərdə bu günə yaxın Afrodit's Bouquet-dən WhatsApp ilə xatırlatma almaq istəyirəm.",
        ],

        'marketing' => [
            'version' => '2026-10-09',
            'text' => "Afrodit's Bouquet-dən WhatsApp ilə kampaniya və təkliflər almaq istəyirəm.",
        ],

    ],

    // The channel that the checkout consents are given for.
    'checkout_consent_channel' => 'whatsapp',

    /*
    |--------------------------------------------------------------------------
    | Audit log retention
    |--------------------------------------------------------------------------
    |
    | Audit rows older than this are removed by `php artisan model:prune`.
    | Consent proof (consent_events) is never pruned.
    |
    */

    'audit_retention_months' => (int) env('CRM_AUDIT_RETENTION_MONTHS', 24),

];
