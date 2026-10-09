<?php

use App\Http\Controllers\TagihanController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Webhook dari gateway: autentikasi lewat signature HMAC, bukan API key.
Route::post('/webhook', WebhookController::class);

Route::middleware('api.key')->group(function () {
    Route::post('/tagihan', [TagihanController::class, 'store']);
    Route::get('/tagihan/{nomorTagihan}', [TagihanController::class, 'show']);
    Route::get('/mahasiswa/{nim}/tagihan', [TagihanController::class, 'indexMahasiswa']);
});
