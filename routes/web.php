<?php

use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Integrations\IntegrationController;
use App\Http\Controllers\Pipelines\LeadController;
use App\Http\Controllers\Pipelines\PipelineController;
use App\Http\Controllers\Pipelines\PipelineStageController;
use App\Messaging\ProviderRegistry;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // El permiso depende del canal (whatsapp.view, tiktok.edit...); lo revisa el controlador.
    Route::get('integrations/{type}', [IntegrationController::class, 'show'])
        ->whereIn('type', ProviderRegistry::channelTypes())
        ->name('integrations.show');
    Route::put('integrations/{type}/connection', [IntegrationController::class, 'update'])
        ->whereIn('type', ProviderRegistry::channelTypes())
        ->name('integrations.credentials.update');
    Route::post('integrations/channels', [IntegrationController::class, 'storeChannel'])
        ->name('integrations.channels.store');
    Route::patch('integrations/channels/{channel}', [IntegrationController::class, 'updateChannel'])
        ->name('integrations.channels.update');
    Route::delete('integrations/channels/{channel}', [IntegrationController::class, 'destroyChannel'])
        ->name('integrations.channels.destroy');

    // Tablero: qué leads ve cada quien lo filtran Lead::visibleTo y LeadPolicy.
    Route::get('pipelines', [PipelineController::class, 'index'])->middleware('permission:leads.view')->name('pipelines.index');
    Route::get('pipelines/{pipeline}', [PipelineController::class, 'show'])->middleware('permission:leads.view')->name('pipelines.show');
    Route::post('leads', [LeadController::class, 'store'])->middleware('permission:leads.create')->name('leads.store');
    Route::patch('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');

    // Configuración: pipelines, columnas, canales y agentes.
    Route::post('pipelines', [PipelineController::class, 'store'])->middleware('permission:pipeline_settings.create')->name('pipelines.store');
    Route::get('pipelines/{pipeline}/settings', [PipelineController::class, 'edit'])->middleware('permission:pipeline_settings.view')->name('pipelines.edit');
    Route::patch('pipelines/{pipeline}', [PipelineController::class, 'update'])->middleware('permission:pipeline_settings.edit')->name('pipelines.update');
    Route::delete('pipelines/{pipeline}', [PipelineController::class, 'destroy'])->middleware('permission:pipeline_settings.delete')->name('pipelines.destroy');
    Route::middleware('permission:pipeline_settings.edit')->scopeBindings()->group(function () {
        Route::post('pipelines/{pipeline}/stages', [PipelineStageController::class, 'store'])->name('pipelines.stages.store');
        Route::put('pipelines/{pipeline}/stages/order', [PipelineStageController::class, 'reorder'])->name('pipelines.stages.reorder');
        Route::patch('pipelines/{pipeline}/stages/{stage}', [PipelineStageController::class, 'update'])->name('pipelines.stages.update');
        Route::delete('pipelines/{pipeline}/stages/{stage}', [PipelineStageController::class, 'destroy'])->name('pipelines.stages.destroy');
    });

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
