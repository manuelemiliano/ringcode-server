<?php
// routes/web.php

use App\Http\Controllers\{
    DashboardsController,
    ProfileController,
    ProjectsController,
    AccountController,
};
use Illuminate\Support\Facades\Route;

// Redirect root to dashboard
Route::get('/', function () { return redirect('/dashboards'); });

// Dashboard routes
Route::get('/dashboards', [DashboardsController::class, 'index'])->name('dashboards.index');
Route::get('/dashboards/darksidebar', [DashboardsController::class, 'darksidebar'])->name('dashboards.darksidebar');

// Profiles routes
Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
Route::get('/profile/creator', [ProfileController::class, 'creator'])->name('profile.creator');
Route::get('/profile/company', [ProfileController::class, 'company'])->name('profile.company');
Route::get('/profile/nft', [ProfileController::class, 'nft'])->name('profile.nft');
Route::get('/profile/blogger', [ProfileController::class, 'blogger'])->name('profile.blogger');
Route::get('/profile/crm', [ProfileController::class, 'crm'])->name('profile.crm');
Route::get('/profile/gamer', [ProfileController::class, 'gamer'])->name('profile.gamer');
Route::get('/profile/feeds', [ProfileController::class, 'feeds'])->name('profile.feeds');
Route::get('/profile/plain', [ProfileController::class, 'plain'])->name('profile.plain');
Route::get('/profile/modal', [ProfileController::class, 'modal'])->name('profile.modal');

// Profiles projects routes
Route::get('/projects/columns3', [ProjectsController::class, 'columns3'])->name('projects.columns3');
Route::get('/projects/columns2', [ProjectsController::class, 'columns2'])->name('projects.columns2');

//varios
Route::get('/profile/works', [ProfileController::class, 'works'])->name('profile.works');
Route::get('/profile/teams', [ProfileController::class, 'teams'])->name('profile.teams');
Route::get('/profile/network', [ProfileController::class, 'network'])->name('profile.network');
Route::get('/profile/activity', [ProfileController::class, 'activity'])->name('profile.activity');
Route::get('/profile/card', [ProfileController::class, 'card'])->name('profile.card');
Route::get('/profile/list', [ProfileController::class, 'list'])->name('profile.list');
Route::get('/profile/empty', [ProfileController::class, 'empty'])->name('profile.empty');


//account
Route::get('/account', [AccountController::class, 'index'])->name('account.index');
Route::get('/account/user', [AccountController::class, 'user'])->name('account.user');
Route::get('/account/company', [AccountController::class, 'company'])->name('account.company');
Route::get('/account/sidebar', [AccountController::class, 'sidebar'])->name('account.sidebar');
Route::get('/account/enterprise', [AccountController::class, 'enterprise'])->name('account.enterprise');
Route::get('/account/plain', [AccountController::class, 'plain'])->name('account.plain');
Route::get('/account/modal', [AccountController::class, 'modal'])->name('account.modal');

//varios
Route::get('/account/integrations', [AccountController::class, 'integrations'])->name('account.integrations');
Route::get('/account/notifications', [AccountController::class, 'notifications'])->name('account.notifications');
Route::get('/account/apikeys', [AccountController::class, 'apikeys'])->name('account.apikeys');
Route::get('/account/appearance', [AccountController::class, 'appearance'])->name('account.appearance');
Route::get('/account/invite', [AccountController::class, 'invite'])->name('account.invite');
Route::get('/account/activity', [AccountController::class, 'activity'])->name('account.activity');