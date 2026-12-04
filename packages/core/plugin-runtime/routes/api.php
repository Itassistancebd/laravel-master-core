<?php

use Illuminate\Support\Facades\Route;
use MasterCore\PluginRuntime\Http\Controllers\PluginCatalogController;
use MasterCore\PluginRuntime\Http\Controllers\PluginAuditTimelineController;
use MasterCore\PluginRuntime\Http\Controllers\PluginPublicationController;
use MasterCore\PluginRuntime\Http\Controllers\RuntimeLifecycleAuditController;

Route::middleware(['api', 'auth:sanctum', 'can:view-plugin-management', 'throttle:30,1'])
    ->prefix('plugins')
    ->name('master-core.plugins.')
    ->group(function (): void {
        Route::get('/', PluginCatalogController::class)->name('index');
        Route::get('/installed', [PluginCatalogController::class, 'installed'])->name('installed');
        Route::get('/{pluginId}/audit-events', [PluginAuditTimelineController::class, 'index'])
            ->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')
            ->middleware('can:view-audit-logs')
            ->name('audit-events');
        Route::get('/{pluginId}/runtime-audit-events', [RuntimeLifecycleAuditController::class, 'index'])
            ->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')
            ->middleware('can:view-plugin-runtime-audit')
            ->name('runtime-audit-events');
        Route::get('/publications', [PluginPublicationController::class, 'index'])
            ->middleware(['can:view-plugin-publications', 'can:view-plugin-publication-history'])
            ->name('publications.index');
        Route::get('/publications/{submissionId}', [PluginPublicationController::class, 'show'])
            ->middleware(['can:view-plugin-publications', 'can:view-plugin-publication-history'])
            ->where('submissionId', '[0-9A-HJKMNP-TV-Z]{26}')
            ->name('publications.show');
        Route::get('/{pluginId}', [PluginCatalogController::class, 'show'])->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')->name('show');
        Route::get('/{pluginId}/configuration', [PluginCatalogController::class, 'configuration'])->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')->name('configuration.show');
        Route::get('/{pluginId}/contributions', [PluginCatalogController::class, 'contributions'])->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')->name('contributions');
    });

Route::middleware(['api', 'auth:sanctum', 'can:submit-plugin-publications', 'throttle:10,1'])
    ->prefix('plugins/publications')
    ->name('master-core.plugins.publications.')
    ->group(function (): void {
        Route::post('/', [PluginPublicationController::class, 'submit'])->name('submit');
    });

Route::middleware(['api', 'auth:sanctum', 'throttle:10,1'])
    ->prefix('plugins/publications/{submissionId}')
    ->name('master-core.plugins.publications.')
    ->where(['submissionId' => '[0-9A-HJKMNP-TV-Z]{26}'])
    ->group(function (): void {
        Route::post('/review', [PluginPublicationController::class, 'review'])->middleware('can:review-plugin-publications')->name('review');
        Route::post('/approve', [PluginPublicationController::class, 'approve'])->middleware('can:approve-plugin-publications')->name('approve');
        Route::post('/reject', [PluginPublicationController::class, 'reject'])->middleware('can:reject-plugin-publications')->name('reject');
        Route::post('/revoke', [PluginPublicationController::class, 'revoke'])->middleware('can:revoke-plugin-publications')->name('revoke');
    });

Route::middleware(['api', 'auth:sanctum', 'can:manage-plugin-installations', 'throttle:10,1'])
    ->prefix('plugins')
    ->name('master-core.plugins.')
    ->group(function (): void {
        Route::post('/{pluginId}/install', [PluginCatalogController::class, 'install'])->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')->name('install');
    });

Route::middleware(['api', 'auth:sanctum', 'can:manage-plugin-configuration', 'throttle:10,1'])
    ->prefix('plugins')
    ->name('master-core.plugins.')
    ->group(function (): void {
        Route::put('/{pluginId}/configuration', [PluginCatalogController::class, 'updateConfiguration'])->where('pluginId', '[a-z0-9]+(?:\.[a-z0-9]+)+')->name('configuration.update');
    });
