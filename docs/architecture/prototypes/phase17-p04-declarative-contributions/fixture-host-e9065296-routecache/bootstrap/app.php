<?php
return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
    ->withKernels()->withMiddleware()->withExceptions()
    ->withRouting(using: static function (): void {
        Illuminate\Support\Facades\Route::get('/core-cache-check', P04CoreHttpController::class);
        Illuminate\Support\Facades\Route::get('/plugin/cache-fixture', P04DeclarativeHttpController::class);
    })
    ->create();