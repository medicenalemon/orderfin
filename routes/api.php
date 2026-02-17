<?php

use Illuminate\Http\Request;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::post('/transactions', [TransactionController::class, 'store']);
    Route::get('/stats', [TransactionController::class, 'stats']);

    Route::post('/categories', function (Request $request) {
        return $request->user()->categories()->create($request->all());
    });
    Route::get('/categories', function (Request $request) {
        return $request->user()->categories()->get();
    });
    Route::get('/analytics/history', [TransactionController::class, 'history']);
    Route::get('/analytics/categories', [TransactionController::class, 'categoryBreakdown']);
});
