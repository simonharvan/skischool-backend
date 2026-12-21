<?php

return [
    // Lesson and attendance times are stored as local wall-clock time, without conversion.
    'local_timezone' => 'Europe/Bratislava',

    // Stands in for an instructor who is not chosen yet; not a real person.
    'placeholder_instructor_email' => 'docasny@instruktor.sk',

    // Name of the placeholder client that marks a lesson as "time off".
    'free_time_client_name' => env('FREE_TIME_CLIENT_NAME', 'Xxx'),

    // Comma separated, lowercase names which are treated as the placeholder client when creating a lesson.
    'free_time_client_name_check' => env('FREE_TIME_CLIENT_NAME_CHECK', 'xxx'),

    'pulse_username' => env('PULSE_USERNAME'),
    'pulse_password' => env('PULSE_PASSWORD'),

    'bulk_gate_app_id' => env('BULK_GATE_APP_ID', 0),
    'bulk_gate_app_token' => env('BULK_GATE_APP_TOKEN', ''),
];
