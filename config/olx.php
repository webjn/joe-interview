<?php

return [
    'base_url' => env('OLX_API_URL', 'https://api.olx.com.lb/api/v1'),

    // Redis keeps OLX responses for three hours between syncs.
    'cache_store' => env('OLX_CACHE_STORE', 'redis'),

    'cache_hours' => 3,
];
