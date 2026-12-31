<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\ValidateUuid;
use Illuminate\Support\Facades\Route;

// Routes publiques ou protégées par un jeton spécifique
Route::get('subscription-plans', [RegistrationController::class, 'plans'])->name('plans.list');                        // API-34
Route::post('tenants/register', [RegistrationController::class, 'register'])->middleware('throttle:signup')->name('tenant.register');
Route::post('tenants/register/payment', [RegistrationController::class, 'pay'])->name('tenant.register_payment');
Route::post('tenants/register/status', [RegistrationController::class, 'status'])->name('tenant.register_status');
Route::post('payments/webhook/{provider}', [RegistrationController::class, 'webhook'])->name('payment.webhook');

Route::prefix('auth')->group(function () {
    Route::post('activate', [AuthController::class, 'activate'])->name('account.activate');                 // API-02
    Route::post('login', [AuthController::class, 'login'])->name('login');                                  // API-03
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');                               // API-04
    Route::post('2fa/verify', [TwoFactorController::class, 'verify'])->name('two_factor.verify');           // API-05
    Route::post('2fa/resend', [TwoFactorController::class, 'resend'])->name('two_factor.resend');           // API-06
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('password.forgot');     // API-12
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');        // API-13
    Route::post('refresh', [AuthController::class, 'refresh'])->name('session.refresh');                    // API-15
});

Route::middleware(Authenticate::class)->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('2fa/enable', [TwoFactorController::class, 'enable'])->name('two_factor.enable');                           // API-07
        Route::post('2fa/confirm', [TwoFactorController::class, 'confirm'])->name('two_factor.confirm');                        // API-08
        Route::post('2fa/disable/request', [TwoFactorController::class, 'requestDisable'])->name('two_factor.disable_request'); // API-09
        Route::post('2fa/disable', [TwoFactorController::class, 'disable'])->name('two_factor.disable');                        // API-10
        Route::get('2fa/status', [TwoFactorController::class, 'status'])->name('two_factor.status');                            // API-11
        Route::patch('change-password', [AuthController::class, 'changePassword'])->name('password.change');                    // API-14
        Route::get('me', [AuthController::class, 'me'])->name('me');                                                            // API-16
        Route::get('security/logs', [AuthController::class, 'securityLogs'])->name('security.logs');                            // API-17
    });

    // API-18 : route canonique ; API-01 : alias exécutant exactement le même code
    foreach (['users' => 'users.create', 'auth/register' => 'users.create_alias'] as $uri => $name) {
        Route::post($uri, [UserController::class, 'store'])->middleware(RequirePermission::class.':users.create')->name($name);
    }
    Route::get('users', [UserController::class, 'index'])->middleware(RequirePermission::class.':users.read')->name('users.list'); // API-19

    // SUPER_ADMIN pour toutes les entreprises, administrateur pour la sienne
    Route::middleware(ValidateUuid::class)->group(function () {
        Route::get('tenants/{id}', [TenantController::class, 'show'])->middleware(RequirePermission::class.':platform.tenants.manage,tenant.read')->name('tenants.show');       // API-27
        Route::patch('tenants/{id}', [TenantController::class, 'update'])->middleware(RequirePermission::class.':platform.tenants.manage,tenant.update')->name('tenants.update'); // API-28
    });

    Route::prefix('subscriptions')->group(function () {
        Route::middleware(RequirePermission::class.':subscriptions.read')->group(function () {
            Route::get('current', [SubscriptionController::class, 'current'])->name('subscriptions.current'); // API-31
            Route::get('usage', [SubscriptionController::class, 'usage'])->name('subscriptions.usage');       // API-35
        });
        Route::middleware(RequirePermission::class.':platform.tenants.manage,subscriptions.manage')->group(function () {
            Route::post('', [SubscriptionController::class, 'store'])->name('subscriptions.create'); // API-30
            Route::prefix('{id}')->middleware(ValidateUuid::class)->group(function () {
                Route::post('renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');    // API-32
                Route::post('cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel'); // API-33
                Route::post('payment', [SubscriptionController::class, 'pay'])->name('subscriptions.payment');
            });
        });
    });

    Route::prefix('tenants')->middleware(RequirePermission::class.':platform.tenants.manage')->group(function () {
        Route::post('', [TenantController::class, 'store'])->name('tenants.create'); // API-25
        Route::patch('{id}/status', [TenantController::class, 'changeStatus'])->middleware(ValidateUuid::class)->name('tenants.status'); // API-29
        Route::get('', [TenantController::class, 'index'])->name('tenants.list'); // API-26
        Route::post('{id}/approve', [TenantController::class, 'approve'])->middleware(ValidateUuid::class)->name('tenants.approve');
        Route::post('{id}/invitation/resend', [TenantController::class, 'resendInvitation'])->middleware(ValidateUuid::class)->name('tenants.invitation_resend');
    });

    Route::prefix('users/{id}')->middleware(ValidateUuid::class)->group(function () {
        Route::get('', [UserController::class, 'show'])->middleware(RequirePermission::class.':users.read')->name('users.show');                      // API-20
        Route::patch('', [UserController::class, 'update'])->middleware(RequirePermission::class.':users.update')->name('users.update');              // API-21
        Route::patch('status', [UserController::class, 'changeStatus'])->middleware(RequirePermission::class.':users.change_status')->name('users.status'); // API-22
        Route::patch('role', [UserController::class, 'changeRole'])->middleware(RequirePermission::class.':users.assign_role')->name('users.role');   // API-23
        Route::post('invitation/resend', [UserController::class, 'resendInvitation'])->middleware(RequirePermission::class.':users.create')->name('users.invitation_resend'); // API-24
    });
});
