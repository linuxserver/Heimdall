<?php

use App\Application;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemRestController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RolesModeOff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

/**
 * Open to anyone: logging in, picking a user and app metadata.
 */
Route::middleware(RolesModeOff::class)->group(function () {
    Route::get('/userselect', [UserController::class, 'selectUser'])->name('user.select');
    // For a visitor without a login. Switching away from one takes the form on the list.
    Route::get('/userselect/{user}', [LoginController::class, 'setUser'])->name('user.set');
    Route::post('/userselect/{user}', [UserController::class, 'switchUser'])->name('user.switch');
    // An ended session may use its link to log in again.
    Route::get('/autologin/{uuid}', [LoginController::class, 'autologin'])->name('user.autologin')
        ->withoutMiddleware(AuthenticateSession::class);
});

Route::get('single/{appid}', function ($appid) {
    // Not response()->json(), which sends {} instead of null for an unknown app
    return JsonResponse::fromJsonString(json_encode(Application::single($appid)));
})->name('single');

Route::get('titlecolour', function (Request $request) {
    $color = $request->input('color');
    if ($color) {
        return title_color($color);
    }
    return '';
})->name('titlecolour');

Auth::routes(['register' => false, 'reset' => false]);

Route::get('/home', [HomeController::class,'index'])->name('home');

Route::get('/health', HealthController::class)->name('health');

/**
 * Behind the dashboard gate ("allowed"): a user who needs a password has to
 * log in first. With roles mode on, "admin" then also requires the admin
 * role. tests/Feature/RouteGateTest.php fails for any route that is in
 * neither group nor its public list.
 */
Route::middleware('allowed')->group(function () {
    // Every role. In roles mode these only show the visitor's own items.
    Route::get('/', [ItemController::class,'dash'])->name('dash');
    Route::get('get_stats/{id}', [ItemController::class,'getStats'])->name('get_stats');
    Route::get('/search/items', [SearchController::class,'items'])->name('search.items');
    Route::get('/search', [SearchController::class,'index'])->name('search');
    Route::get('/search/autocomplete', [SearchController::class,'autocomplete'])->name('search.autocomplete')
        ->middleware('throttle:autocomplete');

    // Everything that reads or changes items, tags, users or settings.
    Route::middleware('admin')->group(function () {
        Route::post('check_app_list', [ItemController::class,'checkAppList'])->name('applist');

        /**
         * Tag Routes
         */
        Route::resource('tags', TagController::class)->except('show');

        Route::name('tags.')->prefix('tag')->group(function () {
            Route::post('/add/{tag}/{item}', [TagController::class, 'add'])->name('add');
            Route::post('/restore/{id}', [TagController::class, 'restore'])->name('restore');
        });

        /**
         * Item Routes
         */
        Route::middleware(['throttle:websitelookup'])->group(function () {
            Route::get('/items/websitelookup/{url}', [ItemController::class, 'websitelookup'])->name('lookup');
        });

        Route::resource('items', ItemController::class);

        Route::name('items.')->prefix('items')->group(function () {
            Route::post('/pin/{id}', [ItemController::class, 'pin'])->name('pin');
            Route::post('/restore/{id}', [ItemController::class, 'restore'])->name('restore');
            Route::post('/unpin/{id}', [ItemController::class, 'unpin'])->name('unpin');
            Route::post('/pintoggle/{id}/{ajax?}/{tag?}', [ItemController::class, 'pinToggle'])->name('pintoggle');
        });

        Route::post('order', [ItemController::class,'setOrder'])->name('items.order');
        Route::post('appload', [ItemController::class,'appload'])->name('appload');
        Route::post('test_config', [ItemController::class,'testConfig'])->name('test_config');

        // The item form loads the config view of an installed app, private
        // ones included: <App>.config, with the app named as by className().
        Route::get('view/{app}.config', function ($app) {
            abort_unless(is_file(app_path('SupportedApps/'.$app.'/config.blade.php')), 404);

            return view('SupportedApps::'.$app.'.config')->render();
        })->where('app', '[\p{L}\p{N}]+');

        Route::resource('users', UserController::class);

        /**
         * Settings.
         */
        Route::name('settings.')->prefix('settings')->group(function () {
            Route::get('/', [SettingsController::class,'index'])->name('index');
            Route::get('edit/{id}', [SettingsController::class,'edit'])->name('edit');
            Route::post('clear/{id}', [SettingsController::class,'clear'])->name('clear');
            Route::patch('edit/{id}', [SettingsController::class,'update']);
        });

        Route::resource('api/item', ItemRestController::class);
        Route::get('import', ImportController::class)->name('items.import');
        Route::post('import/backup', [BackupController::class, 'import'])->name('items.import.backup');
        Route::get('export/backup', [BackupController::class, 'export'])->name('items.export.backup');
    });

    // After the tags resource, so that tags/create is not read as a slug.
    Route::get('tags/{tag}', [TagController::class, 'show'])->name('tags.show');
    Route::get('tag/{slug}', [TagController::class, 'show'])->name('tags.show');
});
