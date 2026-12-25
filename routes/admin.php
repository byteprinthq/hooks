<?php

declare(strict_types=1);

use Hooks\AdminController;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;

// /api/admin/extensions/hooks, administrators only.
require __DIR__.'/both.php';
Route::controller(AdminController::class)->group(function (): void {
    Route::get('/servers', 'servers');
    Route::get('/others', 'others');
    Route::get('/well', 'well');
    Route::get('/well/now', 'look')->middleware('throttle:30,1,hooks-well');
    Route::middleware([RequireSessionAuthentication::class, 'throttle:30,1,hooks-owner'])->group(function (): void {
        Route::put('/well', 'set');
        Route::delete('/others/{sender}', 'dropOther')->whereNumber('sender');
    });
});
