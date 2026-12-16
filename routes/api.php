<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AdminAccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BeneficiaryController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api (bootstrap/app.php). Protected routes
| expect a Laravel Sanctum personal access token:
| Authorization: Bearer <token>
|
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('profile', [ProfileController::class, 'show']);
    Route::match(['put', 'patch'], 'profile', [ProfileController::class, 'update']);
    Route::put('profile/password', [ProfileController::class, 'changePassword']);

    Route::get('accounts', [AccountController::class, 'index']);
    Route::post('accounts', [AccountController::class, 'store']);
    Route::get('accounts/{account}', [AccountController::class, 'show'])
        ->whereNumber('account');
    Route::get('accounts/{account}/balance', [AccountController::class, 'balance'])
        ->whereNumber('account');
    Route::get('accounts/{account}/history', [TransactionController::class, 'history'])
        ->whereNumber('account');
    Route::post('accounts/{account}/co-owners', [AccountController::class, 'addCoOwner']);
    Route::delete('accounts/{account}/co-owners/{user}', [AccountController::class, 'removeCoOwner'])
        ->whereNumber('user');
    Route::post('accounts/{account}/convert-minor', [AccountController::class, 'convertMinor']);
    Route::post('accounts/{account}/request-closure', [AccountController::class, 'requestClosure']);

    Route::get('accounts/{account}/deposits', [TransactionController::class, 'deposits']);
    Route::post('accounts/{account}/deposits', [TransactionController::class, 'storeDeposit']);
    Route::get('accounts/{account}/withdrawals', [TransactionController::class, 'withdrawals']);
    Route::post('accounts/{account}/withdrawals', [TransactionController::class, 'storeWithdrawal']);
    Route::get('accounts/{account}/transfers', [TransactionController::class, 'transfers']);
    Route::post('accounts/{account}/transfers', [TransactionController::class, 'storeTransfer']);

    Route::apiResource('beneficiaries', BeneficiaryController::class);

    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('accounts', [AdminAccountController::class, 'index']);
        Route::post('accounts/{account}/block', [AdminAccountController::class, 'block']);
        Route::post('accounts/{account}/unblock', [AdminAccountController::class, 'unblock']);
        Route::post('accounts/{account}/close', [AdminAccountController::class, 'close']);
    });
});
