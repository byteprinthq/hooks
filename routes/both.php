<?php

declare(strict_types=1);

use Hooks\SendersController;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;

// The same for one server and for the whole panel. Each action checks its own right. Laravel counts every limit without a name in one counter for a
// person, across all extensions, so each kind of request has its own name here.
Route::controller(SendersController::class)->whereNumber(['sender', 'post'])->group(function (): void {
    Route::get('/', 'index');
    Route::get('/kinds', 'kinds');
    Route::get('/verify', 'verify');
    Route::get('/senders/{sender}/posts', 'posts');
    Route::get('/posts/{post}', 'look');
    // An address goes on telling after a key of the panel was taken away, so a key must not make one.
    Route::middleware([RequireSessionAuthentication::class, 'throttle:60,1,hooks-change'])->group(function (): void {
        Route::post('/senders', 'make')->middleware('throttle:20,1,hooks-make');
        Route::put('/senders/{sender}', 'change');
        Route::delete('/senders/{sender}', 'drop');
        Route::put('/senders/{sender}/on', 'turn');
        Route::post('/senders/{sender}/key', 'key');
        Route::post('/senders/{sender}/test', 'test')->middleware('throttle:20,1,hooks-test');
        Route::post('/posts/{post}/again', 'again');
    });
});
