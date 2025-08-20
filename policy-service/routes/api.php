<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PolicyController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/health', function (Request $request) {
    return response()->json([
        "status" => "OK"
    ], 200);
});

Route::get('/ready', function (Request $request) {
    return response()->json([
        "status" => "OK"
    ], 200);
});

Route::prefix('v1')->group(function() {
    Route::get('me', [PolicyController::class, 'index']);
    Route::post('calc', [PolicyController::class, 'calc']);
    Route::post('me/{id}', [PolicyController::class, 'show']); 
    Route::delete('me/{id}', [PolicyController::class, 'destroy']); 
});