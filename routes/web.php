<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BacklogController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\WorkItemController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::resource('projects', ProjectController::class);
    Route::patch('/projects/{project}/profile', [ProjectController::class, 'overrideProfile'])
        ->name('projects.profile.update');
    Route::patch('/projects/{project}/activate', [ProjectController::class, 'activate'])
        ->name('projects.activate');

    Route::get('/members', [ProjectMemberController::class, 'index'])
        ->name('members.index');
    Route::post('/projects/{project}/members', [ProjectMemberController::class, 'store'])
        ->name('projects.members.store');
    Route::delete('/projects/{project}/members/{projectMember}', [ProjectMemberController::class, 'destroy'])
        ->name('projects.members.destroy');

    Route::get('/backlog', [BacklogController::class, 'index'])
        ->name('backlog.index');
    Route::patch('/projects/{project}/backlog/reorder', [BacklogController::class, 'reorder'])
        ->name('projects.backlog.reorder');

    Route::get('/board', [BoardController::class, 'index'])
        ->name('board.index');
    Route::patch('/projects/{project}/board/wip-limits', [BoardController::class, 'updateWipLimits'])
        ->name('projects.board.wip-limits.update');

    Route::scopeBindings()->prefix('projects/{project}/work-items')->name('projects.work-items.')->group(function () {
        Route::get('/', [WorkItemController::class, 'index'])->name('index');
        Route::get('/create', [WorkItemController::class, 'create'])->name('create');
        Route::post('/', [WorkItemController::class, 'store'])->name('store');
        Route::get('/{workItem}', [WorkItemController::class, 'show'])->name('show');
        Route::get('/{workItem}/detail', [WorkItemController::class, 'detail'])->name('detail');
        Route::get('/{workItem}/edit', [WorkItemController::class, 'edit'])->name('edit');
        Route::put('/{workItem}', [WorkItemController::class, 'update'])->name('update');
        Route::patch('/{workItem}/assign', [WorkItemController::class, 'assign'])->name('assign');
        Route::patch('/{workItem}/parent', [WorkItemController::class, 'updateParent'])->name('parent.update');
        Route::patch('/{workItem}/transition', [WorkItemController::class, 'transition'])->name('transition');
        Route::patch('/{workItem}/block', [WorkItemController::class, 'block'])->name('block');
        Route::patch('/{workItem}/unblock', [WorkItemController::class, 'unblock'])->name('unblock');
        Route::delete('/{workItem}', [WorkItemController::class, 'destroy'])->name('destroy');
    });
});
