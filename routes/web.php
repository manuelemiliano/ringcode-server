<?php
// routes/web.php

use App\Http\Controllers\{
    DashboardsController,
    ProfileController,
    ProjectsController,
    AccountController,
    BillingController,
    MembersController,
    SecurityController,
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

//BillingController
Route::get('/billing', [BillingController::class, 'basic'])->name('billing.basic');
Route::get('/billing/enterprise', [BillingController::class, 'enterprise'])->name('billing.enterprise');
Route::get('/billing/plans', [BillingController::class, 'plans'])->name('billing.plans');
Route::get('/billing/history', [BillingController::class, 'history'])->name('billing.history');

//SecurityController
Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
Route::get('/security/overview', [SecurityController::class, 'overview'])->name('security.overview');
Route::get('/security/ipaddresses', [SecurityController::class, 'ipaddresses'])->name('security.ipaddresses');
Route::get('/security/privacy', [SecurityController::class, 'privacy'])->name('security.privacy');
Route::get('/security/device', [SecurityController::class, 'device'])->name('security.device');
Route::get('/security/backup', [SecurityController::class, 'backup'])->name('security.backup');
Route::get('/security/sessions', [SecurityController::class, 'sessions'])->name('security.sessions');
Route::get('/security/log', [SecurityController::class, 'log'])->name('security.log');

//MembersController
Route::get('/members/index', [MembersController::class, 'index'])->name('members.index');
Route::get('/members/teams', [MembersController::class, 'teams'])->name('members.teams');
Route::get('/members/teaminfo', [MembersController::class, 'teaminfo'])->name('members.teaminfo');
Route::get('/members/membersstarter', [MembersController::class, 'membersstarter'])->name('members.membersstarter');
Route::get('/members/teammembers', [MembersController::class, 'teammembers'])->name('members.teammembers');
Route::get('/members/importmembers', [MembersController::class, 'importmembers'])->name('members.importmembers');
Route::get('/members/roles', [MembersController::class, 'roles'])->name('members.roles');
Route::get('/members/toggler', [MembersController::class, 'toggler'])->name('members.toggler');
Route::get('/members/check', [MembersController::class, 'check'])->name('members.check');