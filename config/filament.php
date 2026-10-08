<?php

declare(strict_types=1);

/*
 * Only the keys this application overrides. Laravel merges the rest from
 * vendor/filament/support/config/filament.php.
 *
 * Without `broadcasting.echo` Filament never constructs window.Echo inside a
 * panel, so Livewire `echo-private:` listeners (OperationsDashboard) silently
 * fail to bind. The values mirror resources/js/echo.js so both halves of the
 * application reach the same Reverb server. Null when no key is configured:
 * a checkout without Reverb keeps working on polling.
 */
return [
    'broadcasting' => [
        'echo' => env('VITE_REVERB_APP_KEY') ? [
            'broadcaster' => 'reverb',
            'key' => env('VITE_REVERB_APP_KEY'),
            'wsHost' => env('VITE_REVERB_HOST'),
            'wsPort' => env('VITE_REVERB_PORT', 80),
            'wssPort' => env('VITE_REVERB_PORT', 443),
            'forceTLS' => env('VITE_REVERB_SCHEME', 'https') === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
        ] : null,
    ],
];
