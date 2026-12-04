<?php
return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
    ->withKernels()->withMiddleware()->withExceptions()->withCommands([CHConsoleCommand::class])
    ->withRouting(using: static function (): void {
        Illuminate\Support\Facades\Route::get('/core-probe', CHCoreController::class);
        Illuminate\Support\Facades\Route::get('/plugins/sample', CHHttpController::class);
    })->create();