<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Overview\CardsController;

// with session and CSRF from the web router
Route::prefix('/overview')
    ->middleware([
        'auth.session',
        \Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class,
        \Pterodactyl\Http\Middleware\AdminAuthenticate::class,
        'throttle:30,1,techtyl-overview',
    ])
    ->group(function () {
        Route::post('/cards', [CardsController::class, 'update'])->name('techtyl.overview.cards');
        Route::post('/cards/custom', [CardsController::class, 'store'])->name('techtyl.overview.cards.custom');
    });
