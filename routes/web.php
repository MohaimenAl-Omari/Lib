<?php

use App\Http\Controllers\EquipmentReservationController;
use App\Http\Controllers\LibraryAccountController;
use App\Http\Controllers\LibraryAdminController as Admin;
use App\Http\Controllers\LibraryAuthController as Auth;
use App\Http\Controllers\LibraryCatalogController;
use App\Http\Controllers\LibraryCirculationController;
use App\Http\Controllers\LibraryInventoryController;
use App\Http\Controllers\LibraryReportController;
use App\Http\Controllers\ReadingListController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

Route::get('/', fn () => auth()->check() ? redirect()->route(auth()->user()->homeRoute()) : view('library.login'));
Route::view('/login', 'library.login')->name('login');
Route::middleware('guest')->group(function (): void {
    Route::view('/register', 'library.register')->name('register');
    Route::post('/register', [Auth::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [Auth::class, 'login'])->middleware('throttle:10,1');
});
Route::post('/language/{locale}', function (string $locale) {
    $previous = URL::previous();
    $path = parse_url($previous, PHP_URL_PATH) ?? '/';
    $query = parse_url($previous, PHP_URL_QUERY);
    $destination = '/'.ltrim($path, '/');

    return redirect($destination.($query ? '?'.$query : ''))
        ->withCookie(cookie('library_locale', $locale, 60 * 24 * 365));
})->whereIn('locale', ['en', 'ar'])->name('locale.update');
Route::get('/sso/start', [Auth::class, 'start'])->middleware('throttle:20,1')->name('oidc.start');
Route::get('/sso/callback', [Auth::class, 'callback'])->middleware('throttle:30,1')->name('oidc.callback');
Route::post('/logout', [Auth::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/reading/shared/{token}', [ReadingListController::class, 'shared'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->name('reading.shared');

$libraryRoutes = function (): void {
    Route::get('/catalog', [LibraryCatalogController::class, 'catalog'])->name('catalog');
    Route::get('/loans/mine', [LibraryCirculationController::class, 'loans'])->name('loans');
    Route::get('/holds/mine', [LibraryCirculationController::class, 'holds'])->name('holds');
    Route::get('/reading', [ReadingListController::class, 'readingList'])->name('reading');
    Route::middleware('throttle:40,1')->group(function (): void {
        Route::post('/loans', [LibraryCirculationController::class, 'borrow'])->name('borrow');
        Route::post('/loans/{id}/renew', [LibraryCirculationController::class, 'renew'])->whereNumber('id')->name('renew');
        Route::post('/loans/{id}/return', [LibraryCirculationController::class, 'returnCopy'])->whereNumber('id')->name('return');
        Route::post('/loans/return-barcode', [LibraryCirculationController::class, 'returnBarcode'])->name('return.barcode');
        Route::post('/holds', [LibraryCirculationController::class, 'placeHold'])->name('hold.place');
        Route::post('/holds/{id}/collect', [LibraryCirculationController::class, 'collect'])->whereNumber('id')->name('hold.collect');
        Route::post('/holds/{id}/cancel', [LibraryCirculationController::class, 'cancelHold'])->whereNumber('id')->name('hold.cancel');
        Route::post('/equipment/reservations', [EquipmentReservationController::class, 'reserve'])->name('reserve');
        Route::post('/equipment/reservations/{id}/cancel', [EquipmentReservationController::class, 'cancelReservation'])->whereNumber('id')->name('reserve.cancel');
        Route::post('/reading', [ReadingListController::class, 'updateReadingList'])->name('reading.update');
    });
    Route::prefix('admin')->middleware('library.role:librarian,admin')->name('admin.')->group(function (): void {
        Route::post('/titles', [LibraryInventoryController::class, 'saveTitle'])->name('title.save');
        Route::put('/titles/{id}', [LibraryInventoryController::class, 'saveTitle'])->whereNumber('id')->name('title.update');
        Route::post('/titles/{id}/copies', [LibraryInventoryController::class, 'saveCopy'])->whereNumber('id')->name('copy');
        Route::post('/catalog/import', [LibraryInventoryController::class, 'import'])->middleware('throttle:10,1')->name('import');
        Route::put('/rules', [Admin::class, 'saveRule'])->name('rules');
        Route::get('/demand', [LibraryReportController::class, 'demand'])->name('demand');
        Route::post('/fines/{id}/{action}', [Admin::class, 'settle'])->whereNumber('id')->name('fine');
        Route::get('/audit', [LibraryReportController::class, 'audit'])->middleware('library.role:admin')->name('audit');
    });
};

Route::middleware('auth')->group($libraryRoutes);
Route::middleware(['auth', ValidateCsrfToken::class])
    ->withoutMiddleware(PreventRequestForgery::class)
    ->prefix('api')->name('api.')->group($libraryRoutes);
Route::middleware('auth')->group(function (): void {
    Route::get('/catalog/{id}', [LibraryCatalogController::class, 'title'])->whereNumber('id')->name('title');
    Route::get('/desk', [Admin::class, 'desk'])->middleware('library.role:librarian,admin')->name('desk');
    Route::get('/admin/titles/{id}', [LibraryInventoryController::class, 'editTitle'])->whereNumber('id')->middleware('library.role:librarian,admin')->name('admin.title.edit');
});

Route::prefix('admin/accounts')->name('admin.accounts')->middleware(['auth', 'library.role:admin'])->group(function (): void {
    Route::get('/', [LibraryAccountController::class, 'index']);
    Route::view('/create', 'library.account-form')->name('.create');
    Route::post('/', [LibraryAccountController::class, 'save'])->name('.store');
    Route::get('/{user}/edit', [LibraryAccountController::class, 'edit'])->whereNumber('user')->name('.edit');
    Route::put('/{user}', [LibraryAccountController::class, 'save'])->whereNumber('user')->name('.update');
});
