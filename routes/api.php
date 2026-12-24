<?php

use App\Http\Controllers\Api\HidEventController;
use App\Http\Controllers\Api\HidSeatController;
use App\Http\Controllers\Api\HidTranslateController;
use App\Http\Middleware\VerifyHidSignature;
use Illuminate\Support\Facades\Route;

// A webshopok (felfedezok-hid bővítmény) aláírt kérései.
Route::middleware([VerifyHidSignature::class])->prefix('hid')->group(function () {
    // Értesítés: „order 1234 megváltozott”.
    Route::post('events', HidEventController::class)->middleware('throttle:120,1')->name('hid.events');

    // Közös helykezelés: a pénztár itt kérdezi meg, van-e hely, és itt zárolja a fizetés idejére.
    Route::post('seats/hold', [HidSeatController::class, 'hold'])->middleware('throttle:600,1')->name('hid.seats.hold');
    Route::post('seats/release', [HidSeatController::class, 'release'])->middleware('throttle:600,1')->name('hid.seats.release');

    // „Küldés fordításra” a webshop termékszerkesztőjéből.
    Route::post('translate', HidTranslateController::class)->middleware('throttle:60,1')->name('hid.translate');
});
