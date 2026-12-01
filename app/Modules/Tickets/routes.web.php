<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Tickets\TicketController;

Route::get('/attachments/{attachment}', [TicketController::class, 'attachment'])
    ->whereNumber('attachment')
    ->middleware('throttle:240,1,techtyl-tickets-files');
