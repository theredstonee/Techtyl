<?php
use Illuminate\Support\Facades\Route;
use Pterodactyl\BlueprintFramework\Extensions\{identifier}\Http\MediaController;

Route::get('/media/{file}', [MediaController::class, 'show'])
    ->where('file', '[a-f0-9]{40}')
    ->withoutMiddleware('blueprint')
    ->middleware('throttle:600,1,techtyl-media');

Route::prefix('/designer')
    ->middleware([
        'auth.session',
        \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\RootAdminOnly::class,
        \Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class,
        'throttle:120,1,techtyl-designer',
    ])
    ->group(function () {
        $designer = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Designer\DesignerController::class;
        Route::get('/editor', [$designer, 'page'])->name('techtyl.designer');
        Route::put('/editor', [$designer, 'save'])->name('techtyl.designer.save');
        Route::post('/upload', [$designer, 'upload'])->name('techtyl.designer.upload')->middleware('throttle:12,1,techtyl-upload');
        Route::get('/preview/{page}', [$designer, 'preview'])->name('techtyl.designer.preview')->where('page', 'dashboard|console|login|admin');
    });

Route::group([], base_path('app/BlueprintFramework/Extensions/{identifier}/Overview/routes.web.php'));

\Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules::routes('web');
