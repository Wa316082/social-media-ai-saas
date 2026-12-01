<?php

use App\Http\Controllers\BillingReturnController;
use App\Http\Controllers\PlatformStaffInvitationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Browser return from the SSLCOMMERZ hosted checkout: redirect the
// customer to the web app's billing status page. This grants nothing —
// payment verification still happens only via the API callbacks.
Route::get('/billing/return', BillingReturnController::class)->name('billing.return');

Route::middleware(['signed', 'throttle:6,1'])->get('/platform/staff-invitations/{token}', [PlatformStaffInvitationController::class, 'show'])->name('platform.staff.invitation');
Route::middleware(['signed', 'throttle:6,1'])->post('/platform/staff-invitations/{token}', [PlatformStaffInvitationController::class, 'accept']);

