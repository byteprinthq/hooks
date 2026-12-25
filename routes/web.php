<?php

declare(strict_types=1);

use Hooks\Well;
use Illuminate\Support\Facades\Route;

// /extensions/hooks/up and /extensions/hooks/health. Programs have no session, so nothing of one is made for them. No limit of requests either: it is
// counted in the cache, which may be what is broken. One look serves everybody for some seconds instead.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('/up', [Well::class, 'up']);
    Route::get('/health/{key?}', [Well::class, 'serve'])->where('key', '[A-Za-z0-9]{1,100}');
});
