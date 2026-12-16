<?php

/*
|--------------------------------------------------------------------------
| WhatsApp messaging: reminders and holiday campaigns
|--------------------------------------------------------------------------
|
| Only the official WhatsApp Business Platform (Cloud API) is used. The
| account details - phone number ID, WABA ID, access token, App Secret - are
| entered in the admin panel (WhatsApp → İnteqrasiya) and stored encrypted
| with APP_KEY. They are never written here, in .env or in the frontend.
|
| Until the integration is connected and switched on, nothing is sent and
| nothing is ever recorded as sent.
|
*/

return [

    'whatsapp' => [
        'graph_url' => 'https://graph.facebook.com',
        // Graph API version for new installs; can be changed in the panel.
        'api_version' => 'v26.0',
        // Seconds for one API call / for opening the connection.
        'timeout' => 20,
        'connect_timeout' => 5,
    ],

    // Starting values of the fields on the integration page.
    'defaults' => [
        // Messages per minute, applied by this application.
        'rate_per_minute' => 60,
        // Meta's 24-hour limit of unique recipients for a new business
        // portfolio. Raise it in the panel when Meta raises the limit.
        'daily_limit' => 250,
        // At most one marketing message per customer within this many days,
        // across all campaigns.
        'marketing_gap_days' => 3,
    ],

    // Transient errors are retried after these delays (minutes): 3 retries.
    'retry_delays' => [1, 5, 15],

    // A message still "sending" after this many minutes (the process was
    // killed between the API call and saving its answer) becomes "unknown"
    // and is never sent again automatically.
    'stale_sending_minutes' => 10,

    // A message handed to the queue but not picked up within this many
    // minutes is handed over again (its job never ran).
    'redispatch_after_minutes' => 15,

    'retention' => [
        'messages_months' => 24,
        'webhook_days' => 30,
        'failed_jobs_hours' => 720,
    ],

    // The panel warns when the scheduler has not run for this many minutes.
    'heartbeat_warning_minutes' => 10,

    /*
    | Meta error codes by what we do about them
    | (App\Services\Messaging\ErrorClassifier). A code not listed here fails
    | only that one message.
    */
    'errors' => [
        // Retried after retry_delays; network errors and HTTP 5xx too.
        'transient' => [1, 2, 4, 80007, 130429, 131000, 131016, 133004],
        // The person stopped marketing messages in WhatsApp: consent is withdrawn.
        'opted_out' => [131050],
        // Meta limits messages to this person; not retried.
        'recipient_limit' => [131049, 131056],
        // Not a WhatsApp user / number cannot receive messages.
        'unreachable' => [131026],
        // The template or its parameters: the run is paused for a fix.
        'template' => [132000, 132001, 132005, 132007, 132012, 132015, 132016],
        // Token, permissions, account restrictions: all sending stops.
        'account' => [10, 190, 200, 368, 131031, 131042, 131048],
    ],

    // An incoming WhatsApp text equal to one of these (any letter case)
    // withdraws the customer's WhatsApp consents.
    'stop_words' => ['stop', 'dayan', 'dayandır', 'dayandir'],

    /*
    | Holidays offered in Admin → Bayramlar as one-click suggestions. They are
    | never written to the database by themselves: the admin adds the ones
    | the shop wants, and they start switched off. Holidays whose date moves
    | every year get their date per year from the admin.
    */
    'holiday_suggestions' => [
        ['key' => 'valentines_day', 'name' => '14 Fevral — Sevgililər Günü', 'month' => 2, 'day' => 14],
        ['key' => 'february_23', 'name' => '23 Fevral', 'month' => 2, 'day' => 23],
        ['key' => 'womens_day', 'name' => '8 Mart — Beynəlxalq Qadınlar Günü', 'month' => 3, 'day' => 8],
        ['key' => 'new_year', 'name' => '31 Dekabr — Yeni il', 'month' => 12, 'day' => 31],
        ['key' => 'novruz', 'name' => 'Novruz bayramı', 'month' => null, 'day' => null],
        ['key' => 'ramadan', 'name' => 'Ramazan bayramı', 'month' => null, 'day' => null],
        ['key' => 'qurban', 'name' => 'Qurban bayramı', 'month' => null, 'day' => null],
    ],

    'campaigns' => [
        // "Ordered for this holiday before": orders delivered on the holiday
        // or up to this many days before it, in earlier years.
        'holiday_order_window_days' => 3,
        // Audience is read and turned into messages in chunks of this size.
        'chunk_size' => 500,
    ],

];
