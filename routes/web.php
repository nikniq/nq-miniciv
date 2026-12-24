<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminCacheController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminSystemController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameActionController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MagicLinkController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SocialAuthController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'portal.home')->name('home');
Route::view('/how-to-play', 'portal.guide')->name('guide');
Route::get('/robots.txt', fn () => response(implode("\n", [
    'User-agent: *',
    ...array_map(fn ($p) => "Disallow: {$p}", ['/admin', '/games', '/profile', '/auth', '/login', '/register']),
    '',
    'Sitemap: '.route('sitemap'),
])."\n")->header('Content-Type', 'text/plain'))->name('robots');
Route::get('/sitemap.xml', function () {
    $urls = [route('home'), route('guide'), route('hall')];

    return response()->view('sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
})->name('sitemap');
Route::get('/hall-of-fame', [GameController::class, 'hallOfFame'])->name('hall');

// Play without an account: a guest account is created on the fly.
Route::post('/play', [PlayController::class, 'start'])->middleware('throttle:10,1')->name('play');

// Open to visitors and to guest accounts upgrading themselves; the
// controller bounces fully registered users to their games.
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/auth/email', [MagicLinkController::class, 'send'])->middleware('throttle:5,1')->name('magic.send');
Route::get('/auth/email/verify', [MagicLinkController::class, 'show'])->middleware('throttle:20,1')->name('magic.verify');
Route::post('/auth/email/verify', [MagicLinkController::class, 'verify'])->middleware('throttle:20,1')->name('magic.confirm');
foreach (array_keys(SocialAuthController::PROVIDERS) as $provider) {
    Route::get("/auth/{$provider}", [SocialAuthController::class, 'redirect'])->defaults('provider', $provider)->name("{$provider}.redirect");
    Route::get("/auth/{$provider}/callback", [SocialAuthController::class, 'callback'])->defaults('provider', $provider)->middleware('throttle:20,1')->name("{$provider}.callback");
}

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'throttle:play'])->group(function () {
    Route::get('/games', [GameController::class, 'index'])->name('games.index');
    Route::get('/profile', [GameController::class, 'profile'])->name('profile');
    Route::get('/profile/nickname', [ProfileController::class, 'checkNickname'])->middleware('throttle:60,1')->name('profile.nickname.check');
    Route::put('/profile/nickname', [ProfileController::class, 'updateNickname'])->middleware('throttle:10,1')->name('profile.nickname');
    Route::get('/profile/export', [AccountController::class, 'export'])->middleware('throttle:5,1')->name('account.export');
    Route::delete('/profile', [AccountController::class, 'destroy'])->middleware('throttle:5,1')->name('account.destroy');
    Route::post('/games', [GameController::class, 'store'])->name('games.store');
    Route::get('/games/{game}', [GameController::class, 'show'])->name('games.show');
    Route::get('/games/{game}/panel', [GameController::class, 'panel'])->name('games.panel');
    Route::delete('/games/{game}', [GameController::class, 'destroy'])->name('games.destroy');

    Route::post('/games/{game}/auto', [GameActionController::class, 'auto'])->name('games.auto');
    Route::post('/games/{game}/end-turn', [GameActionController::class, 'endTurn'])->name('games.end-turn');
    Route::post('/games/{game}/found', [GameActionController::class, 'found'])->name('games.found');
    Route::post('/games/{game}/research', [GameActionController::class, 'research'])->name('games.research');
    Route::post('/games/{game}/belief', [GameActionController::class, 'belief'])->name('games.belief');
    Route::post('/games/{game}/upgrade', [GameActionController::class, 'upgrade'])->name('games.upgrade');
    Route::post('/games/{game}/choose', [GameActionController::class, 'choose'])->name('games.choose');
    Route::post('/games/{game}/empires/{empire}/trade', [GameActionController::class, 'trade'])->name('games.trade');
    Route::post('/games/{game}/great-person', [GameActionController::class, 'greatPerson'])->name('games.great-person');
    Route::post('/games/{game}/government', [GameActionController::class, 'government'])->name('games.government');
    Route::post('/games/{game}/promote', [GameActionController::class, 'promote'])->name('games.promote');
    Route::post('/games/{game}/policy', [GameActionController::class, 'policy'])->name('games.policy');
    Route::post('/games/{game}/cities/{city}/build', [GameActionController::class, 'build'])->name('games.build');
    Route::post('/games/{game}/cities/{city}/rename', [GameActionController::class, 'rename'])->name('games.rename');
    Route::post('/games/{game}/cities/{city}/route', [GameActionController::class, 'route'])->name('games.route');
    Route::post('/games/{game}/cities/{city}/scout', [GameActionController::class, 'scout'])->name('games.scout');
    Route::post('/games/{game}/cities/{city}/sell', [GameActionController::class, 'sell'])->name('games.sell');
    Route::post('/games/{game}/cities/{city}/buy', [GameActionController::class, 'buy'])->name('games.buy');
    Route::post('/games/{game}/cities/{city}/attack', [GameActionController::class, 'attack'])->name('games.attack');
    Route::post('/games/{game}/cities/{city}/focus', [GameActionController::class, 'focus'])->name('games.focus');
    Route::post('/games/{game}/cities/{city}/dequeue', [GameActionController::class, 'dequeue'])->name('games.dequeue');
    Route::post('/games/{game}/empires/{empire}/war', [GameActionController::class, 'war'])->name('games.war');
    Route::post('/games/{game}/empires/{empire}/alliance', [GameActionController::class, 'alliance'])->name('games.alliance');
    Route::post('/games/{game}/empires/{empire}/peace', [GameActionController::class, 'peace'])->name('games.peace');
    Route::post('/games/{game}/empires/{empire}/call/{enemy}', [GameActionController::class, 'callToArms'])->name('games.call');
    Route::post('/games/{game}/empires/{empire}/spy', [GameActionController::class, 'spy'])->name('games.spy');
    Route::post('/games/{game}/empires/{empire}/gift', [GameActionController::class, 'gift'])->name('games.gift');
    Route::post('/games/{game}/empires/{empire}/tribute', [GameActionController::class, 'tribute'])->name('games.tribute');
    Route::post('/games/{game}/cities/{city}/raid', [GameActionController::class, 'raid'])->name('games.raid');
    Route::post('/games/{game}/village/gift', [GameActionController::class, 'villageGift'])->name('games.village.gift');
    Route::post('/games/{game}/village/annex', [GameActionController::class, 'villageAnnex'])->name('games.village.annex');
    Route::post('/games/{game}/clear-camp', [GameActionController::class, 'clearCamp'])->name('games.clear-camp');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::get('/games', [AdminController::class, 'games'])->name('games');
    Route::post('/users/{user}/admin', [AdminController::class, 'toggleAdmin'])->name('users.admin');
    Route::post('/users/{user}/reset-name', [AdminController::class, 'resetName'])->name('users.reset-name');
    Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
    Route::delete('/games/{game}', [AdminController::class, 'destroyGame'])->name('games.destroy');
    Route::get('/cache', [AdminCacheController::class, 'index'])->name('cache');
    Route::get('/system', [AdminSystemController::class, 'index'])->name('system');
    Route::post('/cache/forget', [AdminCacheController::class, 'forget'])->name('cache.forget');
    Route::post('/cache/purge', [AdminCacheController::class, 'purgeExpired'])->name('cache.purge');
    Route::post('/cache/clear', [AdminCacheController::class, 'clear'])->name('cache.clear');
});
