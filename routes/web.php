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
    NetworkController,
    AuthenticationController,
    StoreController,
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

//NetworkController
Route::get('/network/index', [NetworkController::class, 'index'])->name('network.index');

Route::get('/network/cardmini', [NetworkController::class, 'cardmini'])->name('network.cardmini');
Route::get('/network/cardteam', [NetworkController::class, 'cardteam'])->name('network.cardteam');
Route::get('/network/cardauthor', [NetworkController::class, 'cardauthor'])->name('network.cardauthor');
Route::get('/network/cardnft', [NetworkController::class, 'cardnft'])->name('network.cardnft');
Route::get('/network/cardsocial', [NetworkController::class, 'cardsocial'])->name('network.cardsocial');

Route::get('/network/tableteam', [NetworkController::class, 'tableteam'])->name('network.tableteam');
Route::get('/network/tableroster', [NetworkController::class, 'tableroster'])->name('network.tableroster');
Route::get('/network/tablemarket', [NetworkController::class, 'tablemarket'])->name('network.tablemarket');
Route::get('/network/tablesaas', [NetworkController::class, 'tablesaas'])->name('network.tablesaas');
Route::get('/network/tablestore', [NetworkController::class, 'tablestore'])->name('network.tablestore');
Route::get('/network/tablevisitors', [NetworkController::class, 'tablevisitors'])->name('network.tablevisitors');

//AuthenticationController
Route::get('/authentication/deactivated', [AuthenticationController::class, 'deactivated'])->name('authentication.deactivated');
Route::get('/authentication/error404', [AuthenticationController::class, 'error404'])->name('authentication.error404');
Route::get('/authentication/welcome', [AuthenticationController::class, 'welcome'])->name('authentication.welcome');
Route::get('/authentication/error500', [AuthenticationController::class, 'error500'])->name('authentication.error500');

Route::get('/authentication/brand2fa', [AuthenticationController::class, 'brand2fa'])->name('authentication.brand2fa');
Route::get('/authentication/brandcheck', [AuthenticationController::class, 'brandcheck'])->name('authentication.brandcheck');
Route::get('/authentication/brandsignin', [AuthenticationController::class, 'brandsignin'])->name('authentication.brandsignin');
Route::get('/authentication/brandsignup', [AuthenticationController::class, 'brandsignup'])->name('authentication.brandsignup');
Route::get('/authentication/brandresetenter', [AuthenticationController::class, 'brandresetenter'])->name('authentication.brandresetenter');
Route::get('/authentication/brandresetcheck', [AuthenticationController::class, 'brandresetcheck'])->name('authentication.brandresetcheck');
Route::get('/authentication/brandresetchange', [AuthenticationController::class, 'brandresetchange'])->name('authentication.brandresetchange');
Route::get('/authentication/brandresetchanged', [AuthenticationController::class, 'brandresetchanged'])->name('authentication.brandresetchanged');

Route::get('/authentication/classiccheck', [AuthenticationController::class, 'classiccheck'])->name('authentication.classiccheck');
Route::get('/authentication/classic2fa', [AuthenticationController::class, 'classic2fa'])->name('authentication.classic2fa');
Route::get('/authentication/classicsignin', [AuthenticationController::class, 'classicsignin'])->name('authentication.classicsignin');
Route::get('/authentication/classicsignup', [AuthenticationController::class, 'classicsignup'])->name('authentication.classicsignup');
Route::get('/authentication/classicresetchange', [AuthenticationController::class, 'classicresetchange'])->name('authentication.classicresetchange');
Route::get('/authentication/classicresetcheck', [AuthenticationController::class, 'classicresetcheck'])->name('authentication.classicresetcheck');
Route::get('/authentication/classicresetenter', [AuthenticationController::class, 'classicresetenter'])->name('authentication.classicresetenter');
Route::get('/authentication/classicresetchanged', [AuthenticationController::class, 'classicresetchanged'])->name('authentication.classicresetchanged');

//StoreController
Route::get('/store/product', [StoreController::class, 'product'])->name('store.product');
Route::get('/store/shopping', [StoreController::class, 'shopping'])->name('store.shopping');
Route::get('/store/wishlist', [StoreController::class, 'wishlist'])->name('store.wishlist');
Route::get('/store/home', [StoreController::class, 'home'])->name('store.home');
Route::get('/store/orders', [StoreController::class, 'orders'])->name('store.orders');
Route::get('/store/receipt', [StoreController::class, 'receipt'])->name('store.receipt');
Route::get('/store/searchgrid', [StoreController::class, 'searchgrid'])->name('store.searchgrid');
Route::get('/store/searchlist', [StoreController::class, 'searchlist'])->name('store.searchlist');
Route::get('/store/checkoutplaced', [StoreController::class, 'checkoutplaced'])->name('store.checkoutplaced');
Route::get('/store/checkoutsummary', [StoreController::class, 'checkoutsummary'])->name('store.checkoutsummary');
Route::get('/store/checkoutpayment', [StoreController::class, 'checkoutpayment'])->name('store.checkoutpayment');
Route::get('/store/checkoutshipping', [StoreController::class, 'checkoutshipping'])->name('store.checkoutshipping');