<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing\WebhookController;

Route::post('/webhook', [WebhookController::class, 'handle'])
    ->withoutMiddleware('blueprint')
    ->middleware('throttle:600,1,techtyl-billing-webhook');
