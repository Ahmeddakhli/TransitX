<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Notification retention and reminder schedule
|--------------------------------------------------------------------------
|
| This file lives in the root config directory so `config:cache` resolves its
| env() calls at build time. The equivalent block in
| Modules/Notifications/config/config.php holds the same keys with literal
| defaults and no env(), because a module config is merged after a cached
| config has already been loaded — env() there returns null in production.
|
*/

return [
    'retention' => [
        // Read: the user has seen it, it is history.
        'read_days' => (int) env('NOTIFICATIONS_RETAIN_READ_DAYS', 90),

        // Unread and routine: still worth showing, not forever.
        'unread_days' => (int) env('NOTIFICATIONS_RETAIN_UNREAD_DAYS', 180),

        // Unread and critical: a cancellation or security alert the user has
        // never opened. Deleting it destroys the only record that they were
        // told, so it is kept longest.
        'critical_days' => (int) env('NOTIFICATIONS_RETAIN_CRITICAL_DAYS', 365),
    ],

    'reminders' => [
        'hours_before' => (int) env('NOTIFICATIONS_REMINDER_HOURS', 2),
        'window_minutes' => (int) env('NOTIFICATIONS_REMINDER_WINDOW', 5),
    ],
];
