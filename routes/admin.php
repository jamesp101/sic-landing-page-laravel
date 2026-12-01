<?php

// Admin pages. Controllers: App\Http\Controllers\Admin\*. Every controller method calls App\Support\Authz
// (through App\Admin\AdminPage) first; the `auth` middleware only redirects signed-out visitors to /login.
use App\Http\Controllers\Admin\AiController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DownloadController;
use App\Http\Controllers\Admin\FooterController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\NavLinkController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, '__invoke'])->name('dashboard');
    Route::redirect('/admin', '/dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/analytics', [AnalyticsController::class, '__invoke'])->name('analytics');

        Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
        Route::get('/posts/create', [PostController::class, 'create'])->name('posts.create');
        Route::get('/posts/{id}/edit', [PostController::class, 'edit'])->name('posts.edit');

        Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
        Route::get('/pages/create', [PageController::class, 'create'])->name('pages.create');
        Route::get('/pages/{id}/edit', [PageController::class, 'edit'])->name('pages.edit');
        // The saved Page as visitors would see it, drafts included (signed-in, never cached).
        Route::get('/pages/{id}/preview', [PageController::class, 'preview'])->name('pages.preview');
        // The Page as edited, unsaved, as visitors would see it: the page editor's "View page" frame (stores nothing).
        Route::post('/pages/live-preview', [PageController::class, 'livePreview'])->name('pages.live-preview');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::get('/departments/{id}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::get('/departments/{id}/members', [MemberController::class, '__invoke'])->name('departments.members');

        Route::get('/navlinks', [NavLinkController::class, '__invoke'])->name('navlinks.index');
        Route::get('/footer', [FooterController::class, '__invoke'])->name('footer');
        Route::get('/ai', [AiController::class, '__invoke'])->name('ai');

        Route::get('/downloads', [DownloadController::class, 'index'])->name('downloads.index');
        Route::get('/downloads/create', [DownloadController::class, 'create'])->name('downloads.create');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::get('/users/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
    });
});
