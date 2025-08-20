<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;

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

Route::prefix('v1')->group(function () {  
    Route::group(['middleware' => 'auth:api'], function () {  
        Route::post('me', [UserController::class, 'me']);
        Route::put('me', [UserController::class, 'update']);
        Route::delete('me', [UserController::class, 'destroy']);
    });
});