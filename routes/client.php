<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Http\ClientController;

Route::get('/bootstrap', [ClientController::class, 'bootstrap']);

Route::get('/settings', [ClientController::class, 'settings']);
Route::patch('/settings', [ClientController::class, 'updateSettings']);

Route::post('/background', [ClientController::class, 'uploadBackground'])->middleware('throttle:12,1,techtyl-upload');
Route::delete('/background', [ClientController::class, 'deleteBackground']);

Route::middleware(AuthenticateServerAccess::class)->group(function () {
    Route::post('/servers/{server}/banner', [ClientController::class, 'uploadBanner'])->middleware('throttle:12,1,techtyl-upload');
    Route::delete('/servers/{server}/banner', [ClientController::class, 'deleteBanner']);
});

Route::get('/folders', [ClientController::class, 'folderIndex']);
Route::post('/folders', [ClientController::class, 'folderStore']);
Route::put('/folders/order', [ClientController::class, 'folderOrder']);
Route::patch('/folders/{folder}', [ClientController::class, 'folderUpdate'])->whereNumber('folder');
Route::delete('/folders/{folder}', [ClientController::class, 'folderDelete'])->whereNumber('folder');
Route::put('/folders/{folder}/servers', [ClientController::class, 'folderServers'])->whereNumber('folder');

if (is_file(base_path('app/BlueprintFramework/Extensions/{identifier}/Account/routes.client.php'))) {
    Route::prefix('/account')->group(base_path('app/BlueprintFramework/Extensions/{identifier}/Account/routes.client.php'));
}

\Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules::routes('client');
