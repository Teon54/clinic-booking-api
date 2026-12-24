<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'Clinic Booking & CRM API',
    'version' => 'v1',
    'docs' => 'See README.md / docs/api.md',
]));
