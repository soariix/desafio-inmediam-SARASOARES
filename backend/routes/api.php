<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\CheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['message' => 'ok']);
});

Route::post('/checkout', [CheckoutController::class, 'process']);

Route::get('/billing/{id}', [BillingController::class, 'show']);

Route::post('/billing/{id}/pay', [BillingController::class, 'pay'])
    ->middleware('throttle:5,1');
