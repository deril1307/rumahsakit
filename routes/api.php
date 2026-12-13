<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Route::apiResource('poliklinik', App\Http\Controllers\PoliklinikController::class);
// Route::apiResource('dokter', App\Http\Controllers\DokterController::class);
// Route::apiResource('pasien', App\Http\Controllers\PasienController::class);
// Route::apiResource('kunjungan', App\Http\Controllers\KunjunganController::class);