<?php

// Pages (App\Http\Controllers\Site\PageController). Loaded after every other route file (bootstrap/app.php), so each
// existing route keeps its address: a Page only answers where nothing else does. Slugs that could never be reached
// are refused when a Page is saved (App\Pages\ReservedSlugs).
use App\Http\Controllers\Site\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/departments/{department}/{slug}', [PageController::class, 'department'])
    ->where(['department' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'])
    ->name('pages.department');
Route::get('/{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('pages.show');
