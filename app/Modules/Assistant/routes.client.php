<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Assistant\Controller;

Route::get('/state', [Controller::class, 'state']);

Route::get('/conversations', [Controller::class, 'conversations']);
Route::delete('/conversations', [Controller::class, 'deleteAll']);
Route::get('/conversations/{conversation}', [Controller::class, 'conversation'])->where('conversation', '[0-9]{1,9}');
Route::delete('/conversations/{conversation}', [Controller::class, 'deleteConversation'])->where('conversation', '[0-9]{1,9}');

Route::post('/chat', [Controller::class, 'chat'])->middleware('throttle:90,1,techtyl-assistant');
