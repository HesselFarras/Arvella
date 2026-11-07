<?php

use App\Http\Controllers\ApiController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));
Route::get('/health', fn () => response()->json(['status' => 'ok', 'app' => config('app.name'), 'database' => DB::connection()->getDatabaseName()]));
Route::get('/start', fn () => view('access', ['eventCode' => null, 'standalone' => true]));
Route::get('/capture', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/result', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/print', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/photobooth', fn () => view('access', ['eventCode' => null, 'standalone' => true]));
Route::get('/photobooth/capture', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/event/{eventCode}', fn (string $eventCode) => view('access', ['eventCode' => $eventCode, 'standalone' => false]));
Route::get('/event/{eventCode}/capture', fn (string $eventCode) => view('guest', ['eventCode' => $eventCode, 'standalone' => false]));
Route::get('/dashboard/{eventCode}', fn (string $eventCode) => view('dashboard', ['eventCode' => $eventCode]));
Route::get('/dashboard/{eventCode}/{page}', fn (string $eventCode, string $page) => view('dashboard', ['eventCode' => $eventCode, 'page' => $page]))->whereIn('page', ['overview', 'settings', 'booths', 'tags', 'frames', 'radar', 'analytics']);
Route::get('/privacy', fn () => view('privacy'));
Route::get('/terms', fn () => view('terms'));
Route::get('/how-it-works', fn () => view('how-it-works'));
Route::get('/for-organizers', fn () => view('for-organizers'));
Route::prefix('api')->middleware('throttle:60,1')->group(function () {
    Route::get('/events/default', [ApiController::class, 'defaultEvent']);
    Route::get('/events/resolve/{eventCode}', [ApiController::class, 'bootstrap']);
    Route::get('/events/{eventCode}', [ApiController::class, 'bootstrap']);
    Route::post('/events/{eventCode}/sessions', [ApiController::class, 'session']);
    Route::post('/sessions/{sessionId}/photo', [ApiController::class, 'photo']);
    Route::delete('/sessions/{sessionId}', [ApiController::class, 'destroySession']);
    Route::post('/sessions/{sessionId}/interests', [ApiController::class, 'interests']);
    Route::post('/sessions/{sessionId}/print', [ApiController::class, 'print']);
    Route::get('/events/{eventCode}/metrics', [ApiController::class, 'metrics']);
    Route::put('/events/{eventCode}', [ApiController::class, 'updateEvent']);
    Route::get('/events/{eventCode}/booths', [ApiController::class, 'booths']);
    Route::post('/events/{eventCode}/booths', [ApiController::class, 'storeBooth']);
    Route::post('/events/{eventCode}/tags', [ApiController::class, 'storeTag']);
    Route::delete('/events/{eventCode}/tags/{id}', [ApiController::class, 'destroyTag']);
    Route::post('/events/{eventCode}/frame', [ApiController::class, 'storeFrame']);
});
