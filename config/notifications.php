<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Notification Queue Connection
    |--------------------------------------------------------------------------
    |
    | Determines which queue connection handles database notification delivery
    | after database transactions commit. Defaults to 'sync' so in-app
    | notifications persist immediately after commit without requiring a
    | separate worker process; set NOTIFICATION_QUEUE_CONNECTION=redis in
    | production if asynchronous worker dispatch is desired.
    |
    */
    'queue_connection' => env('NOTIFICATION_QUEUE_CONNECTION', 'sync'),

    /*
    |--------------------------------------------------------------------------
    | Default Pagination Limits
    |--------------------------------------------------------------------------
    */
    'default_per_page' => 20,
    'max_per_page' => 100,
];
