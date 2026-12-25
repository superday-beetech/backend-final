<?php

declare(strict_types=1);

return [
    'rateLimits' => [
        // Login berbasis session: batasi percobaan kredensial per identitas/IP.
        'AuthController::login' => [
            'limit'       => 5,
            'minutes'     => 1,
            'fail_closed' => true,
        ],

        // Login token untuk klien non-browser.
        'AuthTokenController::login' => [
            'limit'       => 10,
            'minutes'     => 1,
            'fail_closed' => true,
        ],
    ],
];
