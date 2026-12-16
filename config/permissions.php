<?php

/*
|--------------------------------------------------------------------------
| Admin roles and permissions
|--------------------------------------------------------------------------
|
| Every permission is registered as a Gate in AppServiceProvider. The owner
| passes every Gate (Gate::before); the other roles get exactly the list
| below. Routes check permissions with `can:` middleware - hiding a button
| in Blade is only cosmetic, the server makes the decision.
|
*/

$receptionist = [
    'view_customers',
    'view_customer_contact',
    'edit_customers',
    'manage_events',
    'view_orders',
    'manage_orders',
];

$manager = [
    ...$receptionist,
    'manage_products',
    'manage_campaigns',
];

$admin = [
    ...$manager,
    'send_campaigns',
    'manage_templates',
    'manage_reminder_rules',
    'view_audit_log',
    'manage_settings',
];

return [

    'permissions' => [
        ...$admin,
        'export_customers',
        'anonymize_customers',
        'manage_admins',
    ],

    'roles' => [
        'owner' => ['*'],
        'admin' => $admin,
        'manager' => $manager,
        'receptionist' => $receptionist,
    ],

];
