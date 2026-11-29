<?php

use App\Http\Controllers\PlatformStaffInvitationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['signed', 'throttle:6,1'])->get('/platform/staff-invitations/{token}', [PlatformStaffInvitationController::class, 'show'])->name('platform.staff.invitation');
Route::middleware(['signed', 'throttle:6,1'])->post('/platform/staff-invitations/{token}', [PlatformStaffInvitationController::class, 'accept']);

