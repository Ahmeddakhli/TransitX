<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Notifications module defaults
|--------------------------------------------------------------------------
|
| Deliberately no env() calls here. A module config is merged during
| register(), which happens *after* a cached config is loaded, so env() would
| return null on any deployment that runs `config:cache` — silently replacing
| every value below with nothing. The overridable values live in the root
| config/notifications.php, which is cached correctly; this file only supplies
| the defaults that apply when that file is absent.
|
*/

return [
    'name' => 'Notifications',

    /*
    | How long notification rows are kept. Different by state, because the
    | rows are not equally disposable: a read notification is history, but an
    | unread *critical* one — a cancellation, a security alert — is the only
    | record that the user was ever told, so it is kept longest.
    |
    | Nothing financial is pruned. Notifications copy facts that live in
    | bookings, payments and the delivery log; those are untouched.
    */
    'retention' => [
        'read_days' => 90,
        'unread_days' => 180,
        'critical_days' => 365,
    ],

    /*
    | How far before departure passengers are reminded. Configurable rather
    | than hardcoded, because how early is useful depends on journey length
    | and on the operator.
    */
    'reminders' => [
        'hours_before' => 2,
        'window_minutes' => 5,
    ],
];
