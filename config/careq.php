<?php

/*
|--------------------------------------------------------------------------
| CareQ Intelligence Tuning
|--------------------------------------------------------------------------
|
| Deterministic, server-side parameters for the queue estimator, the
| "Leave Now" departure alert, and the public busyness snapshot. No
| external APIs — everything derives from local queue data.
|
*/

return [
    // M/M/c-inspired estimator: mean consultation length when too few
    // completed tickets exist today to be statistically meaningful.
    'default_service_mins' => 10,
    'min_service_samples' => 3,

    // Outlier filter for the rolling service-time average (minutes).
    'max_service_mins' => 180,

    // Assumed urban Malaysian driving speed (km/h) — accounts for
    // traffic lights, town speeds, and clinic parking.
    'avg_travel_speed_kmh' => 25,

    // Safety buffer added to the travel estimate before firing the
    // "Leave Now" alert (minutes).
    'departure_buffer_mins' => 5,

    // Public busyness tiers (checked in order: busy → moderate → quiet).
    'busyness' => [
        'busy_wait_mins' => 50,
        'busy_waiting_count' => 15,
        'moderate_wait_mins' => 25,
        'moderate_waiting_count' => 5,
    ],
];
