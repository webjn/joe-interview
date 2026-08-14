<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn(): array => [
    'name' => config('app.name'),
    'api' => url('/api/v1'),
    'health' => url('/up'),
]);
