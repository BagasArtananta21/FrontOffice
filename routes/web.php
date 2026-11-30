<?php

use App\Http\Controllers\DisplayController;
use App\Http\Controllers\Auth\LoginController;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if (! $user) {
        return view('landing');
    }

    return redirect()->to(app(AuthService::class)->panelUrlFor($user)) ;
}) -> middleware('not_display');


Route::middleware(['guest'])->group(function (){
    Route::get('/login', [LoginController::class, 'create']) -> name('login');
    Route::post('/login', [LoginController::class, 'store']) 
        ->middleware('throttle:login')     
        ->name('login.store');
});

Route::get('/open-display', [DisplayController::class, 'open'])
    ->middleware('auth')
    ->name('display.open');

Route::get('/display/pair', [DisplayController::class, 'pairForm'])
    ->name('display.pair');

Route::post('/display/pair', [DisplayController::class, 'pair'])
    ->middleware('throttle:5,1')
    ->name('display.pair.store');

Route::middleware('display')
    ->prefix('display')
    ->name('display.')
    ->group(function(){
        Route::get('/', [DisplayController::class, 'show'])->name('show');
        Route::get('/status', [DisplayController::class, 'status'])->name('status');
        
        if (app()->isLocal()) {
            Route::get('/unpair', [DisplayController::class, 'unpair'])->name('unpair');
        }
        
        Route::post('/kunjungan', [DisplayController::class, 'storeVisit'])
            ->middleware('throttle:display-submit')
            ->name('kunjungan.store');
        
        Route::get('/terima-kasih', [DisplayController::class, 'confirmation'])
            ->name('confirmation');

        Route::post('/tanda-tangan', [DisplayController::class, 'storeSignature'])
            ->middleware('throttle:display-submit')
            ->name('signature.store');
    });

if (app()->isLocal()) {
    Route::get('/_error/{code}', fn (int $code) => abort($code))->whereIn('code', [403, 404, 419, 500]);
}

Route::fallback(fn () => abort(404));