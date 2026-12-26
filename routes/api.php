<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\BotController;
use App\Http\Middleware\VerifyBotToken;

Route::prefix('bot')->middleware(VerifyBotToken::class)->group(function () {
    Route::get('/ping', [BotController::class, 'ping']);
    Route::get('/cek', [BotController::class, 'cekData']);
    Route::post('/message', [BotController::class, 'message']);
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
