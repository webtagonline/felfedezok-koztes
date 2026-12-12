<?php

use App\Http\Controllers\Api\HidEventController;
use App\Http\Middleware\VerifyHidSignature;
use Illuminate\Support\Facades\Route;

// A webshopok (felfedezok-hid bővítmény) aláírt értesítései.
Route::post('hid/events', HidEventController::class)
    ->middleware([VerifyHidSignature::class, 'throttle:120,1'])
    ->name('hid.events');
