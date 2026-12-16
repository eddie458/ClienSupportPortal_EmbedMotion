<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function () {
    Route::get('auth/session', [AccessController::class, 'session']);
    Route::post('auth/login', [AccessController::class, 'login'])->middleware('throttle:login');
    Route::post('auth/recovery', [AccessController::class, 'recover'])->middleware('throttle:recovery');
    Route::post('auth/reset', [AccessController::class, 'reset'])->middleware('throttle:recovery');
    Route::post('auth/invitations/accept', [AccessController::class, 'accept'])->middleware('throttle:recovery');

    Route::middleware('auth')->group(function () {
        Route::get('auth/me', [AccessController::class, 'me']);
        Route::post('auth/logout', [AccessController::class, 'logout']);
        Route::patch('auth/locale', [AccessController::class, 'locale']);
        Route::get('projects', [SupportController::class, 'projects']);
        Route::get('dashboard', [SupportController::class, 'dashboard']);
        Route::get('notifications', [SupportController::class, 'notifications']);
        Route::post('notifications/{id}/read', [SupportController::class, 'read'])->whereNumber('id');

        Route::get('tickets', [TicketController::class, 'index']);
        Route::post('tickets', [TicketController::class, 'store']);
        Route::whereNumber('ticket')->prefix('tickets/{ticket}')->group(function () {
            Route::get('', [TicketController::class, 'show']);
            Route::patch('', [TicketController::class, 'update']);
            Route::get('comments', [TicketController::class, 'comments']);
            Route::post('comments', [TicketController::class, 'comment']);
            Route::post('attachments', [TicketController::class, 'upload']);
            Route::get('history', [TicketController::class, 'history']);
            Route::post('status', [TicketController::class, 'status']);
            Route::post('assignments', [TicketController::class, 'assign']);
        });
        Route::get('attachments/{id}/download', [TicketController::class, 'download'])->whereNumber('id');

        Route::prefix('admin')->group(function () {
            Route::get('organizations', [AdministrationController::class, 'organizations']);
            Route::post('organizations', [AdministrationController::class, 'organization']);
            Route::patch('organizations/{organization}', [AdministrationController::class, 'organization']);
            Route::post('projects', [AdministrationController::class, 'project']);
            Route::patch('projects/{project}', [AdministrationController::class, 'project']);
            Route::get('projects/{project}/members', [AdministrationController::class, 'members']);
            Route::put('projects/{project}/members/{user}', [AdministrationController::class, 'membership']);
            Route::get('users', [AdministrationController::class, 'users']);
            Route::post('users', [AdministrationController::class, 'invite']);
            Route::patch('users/{user}', [AdministrationController::class, 'user']);
            Route::post('users/{user}/invitation', [AdministrationController::class, 'reinvite']);
            Route::get('settings', [AdministrationController::class, 'settings']);
            Route::patch('settings', [AdministrationController::class, 'saveSettings']);
        });
    });
});

Route::get('/{path?}', function () {
    $entry = config('portal.public_path').'/portal/index.html';

    return is_file($entry)
        ? response()->file($entry, ['Cache-Control' => 'no-cache'])
        : response('Build the frontend with npm run build from frontend/.', 503);
})->where('path', '^(?!api(?:/|$)|portal(?:/|$)).*');
