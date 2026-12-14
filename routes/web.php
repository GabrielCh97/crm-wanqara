<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Integrations\MetaIntegrationController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // The permission depends on the channel type (whatsapp.view, instagram.edit...), so the controller checks it.
    Route::get('integrations/{type}', [MetaIntegrationController::class, 'show'])
        ->whereIn('type', MetaIntegrationController::CHANNEL_TYPES)
        ->name('integrations.show');
    Route::put('integrations/{type}/connection', [MetaIntegrationController::class, 'update'])
        ->whereIn('type', MetaIntegrationController::CHANNEL_TYPES)
        ->name('integrations.meta.update');
    Route::post('integrations/meta/channels', [MetaIntegrationController::class, 'storeChannel'])
        ->name('integrations.meta.channels.store');
    Route::patch('integrations/meta/channels/{channel}', [MetaIntegrationController::class, 'updateChannel'])
        ->name('integrations.meta.channels.update');
    Route::delete('integrations/meta/channels/{channel}', [MetaIntegrationController::class, 'destroyChannel'])
        ->name('integrations.meta.channels.destroy');

    Route::get('users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::post('users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
    Route::patch('users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->name('users.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete')->name('users.destroy');

    Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('roles.store');
    Route::patch('roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->name('roles.destroy');
});

require __DIR__.'/settings.php';
