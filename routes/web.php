<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\AuthController;
use App\Models\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

$ownedEvent = function (string $eventCode) {
    $event = Event::whereRaw('lower(event_code) = ?', [mb_strtolower($eventCode)])->firstOrFail();
    Gate::authorize('view', $event);

    return $event;
};

Route::get('/', fn () => view('welcome'));
Route::get('/health', fn () => response()->json(['status' => 'ok', 'app' => config('app.name')]));
Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth');
Route::get('/start', fn () => view('access', ['eventCode' => null, 'standalone' => true]));
Route::get('/booth', fn () => view('access', ['eventCode' => null, 'standalone' => true, 'offline' => true]));
Route::get('/capture', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/result', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/print', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/photobooth', fn () => view('access', ['eventCode' => null, 'standalone' => true]));
Route::get('/photobooth/capture', fn () => view('guest', ['eventCode' => null, 'standalone' => true]));
Route::get('/duo', fn () => view('duo', ['token' => null]));
Route::get('/duo/{token}', function (string $token) {
    if (request()->boolean('guest')) {
        return view('duo-guest', ['token' => $token]);
    }

    return view('duo-room', ['token' => $token]);
});
Route::get('/event/{eventCode}', fn (string $eventCode) => view('access', ['eventCode' => $eventCode, 'standalone' => false]));
Route::get('/event/{eventCode}/capture', fn (string $eventCode) => view('guest', ['eventCode' => $eventCode, 'standalone' => false]));
Route::middleware('auth')->group(function () use ($ownedEvent) {
    Route::get('/organizer', fn () => view('organizer'));
    Route::get('/operator', function () {
        abort_unless(in_array(auth()->user()->role, ['admin', 'operator'], true), 403, 'Akses operator ditolak.');

        return view('operator');
    });
    Route::get('/reports', function () {
        abort_unless(auth()->user()->role === 'admin', 403, 'Akses moderation ditolak.');

        return view('reports');
    });
    Route::get('/dashboard/{eventCode}', function (string $eventCode) use ($ownedEvent) {
        $ownedEvent($eventCode);

        return view('dashboard', ['eventCode' => $eventCode]);
    });
    Route::get('/dashboard/{eventCode}/{page}', function (string $eventCode, string $page) use ($ownedEvent) {
        $ownedEvent($eventCode);

        return view('dashboard', ['eventCode' => $eventCode, 'page' => $page]);
    })->whereIn('page', ['overview', 'settings', 'booths', 'tags', 'frames', 'radar', 'analytics']);
});
Route::get('/privacy', fn () => view('privacy'));
Route::get('/terms', fn () => view('terms'));
Route::get('/how-it-works', fn () => view('how-it-works'));
Route::get('/for-organizers', fn () => view('for-organizers'));
Route::prefix('api')->middleware('throttle:60,1')->group(function () {
    Route::post('/duo/rooms', [ApiController::class, 'createDuoRoom'])->middleware('throttle:10,1');
    Route::post('/duo/rooms/resolve', [ApiController::class, 'resolveDuoCode'])->middleware('throttle:30,1');
    Route::post('/duo/{token}/signal', [ApiController::class, 'duoSignal'])->middleware('throttle:120,1');
    Route::get('/duo/{token}/state', [ApiController::class, 'duoState'])->middleware('throttle:120,1');
    Route::post('/duo/{token}/report', [ApiController::class, 'reportDuo'])->middleware('throttle:5,1');
    Route::post('/duo/{token}/block', [ApiController::class, 'blockDuo']);
    Route::delete('/duo/{token}', [ApiController::class, 'leaveDuo']);
    Route::get('/events/default', [ApiController::class, 'defaultEvent']);
    Route::get('/events/resolve/{eventCode}', [ApiController::class, 'bootstrap']);
    Route::get('/events/{eventCode}/frames/{id}/image', [ApiController::class, 'frame']);
    Route::get('/events/{eventCode}', [ApiController::class, 'bootstrap']);
    Route::post('/events/{eventCode}/sessions', [ApiController::class, 'session'])->middleware('throttle:10,1');
    Route::post('/sessions/{sessionId}/photo', [ApiController::class, 'photo'])->middleware('throttle:30,1');
    Route::get('/sessions/{sessionId}/photo', [ApiController::class, 'showPhoto'])->name('sessions.photo');
    Route::delete('/sessions/{sessionId}', [ApiController::class, 'destroySession']);
    Route::post('/sessions/{sessionId}/interests', [ApiController::class, 'interests']);
    Route::get('/radar/candidates', [ApiController::class, 'radarCandidates']);
    Route::post('/radar/request', [ApiController::class, 'sendMatchRequest'])->middleware('throttle:30,1');
    Route::get('/radar/inbox', [ApiController::class, 'radarInbox']);
    Route::post('/radar/respond', [ApiController::class, 'respondMatchRequest']);
    Route::post('/radar/cancel', [ApiController::class, 'cancelMatchRequest']);
    Route::post('/sessions/{sessionId}/print', [ApiController::class, 'print']);
    Route::get('/sessions/{sessionId}/print-status', [ApiController::class, 'printStatus']);
    Route::get('/events/{eventCode}/metrics', [ApiController::class, 'metrics'])->middleware('auth');
    Route::post('/metrics', [ApiController::class, 'metric'])->middleware('throttle:30,1');
    Route::get('/events/{eventCode}/print-queue', [ApiController::class, 'printQueue'])->middleware('auth');
    Route::post('/print-jobs/{id}/claim', [ApiController::class, 'claimPrintJob'])->middleware('auth');
    Route::post('/print-jobs/{id}/done', [ApiController::class, 'completePrintJob'])->middleware('auth');
    Route::post('/print-jobs/{id}/failed', [ApiController::class, 'failPrintJob'])->middleware('auth');
    Route::get('/events', [ApiController::class, 'events'])->middleware('auth');
    Route::post('/events', [ApiController::class, 'createEvent'])->middleware('auth');
    Route::put('/events/{eventCode}', [ApiController::class, 'updateEvent'])->middleware('auth');
    Route::get('/reports', [ApiController::class, 'reports'])->middleware('auth');
    Route::delete('/reports/{id}', [ApiController::class, 'destroyReport'])->middleware('auth');
    Route::get('/events/{eventCode}/qr', [ApiController::class, 'qr'])->middleware('auth');
    Route::get('/events/{eventCode}/sponsor-logo', [ApiController::class, 'sponsorLogo']);
    Route::post('/events/{eventCode}/sponsor-logo', [ApiController::class, 'storeSponsorLogo'])->middleware('auth');
    Route::get('/events/{eventCode}/booths', [ApiController::class, 'booths'])->middleware('auth');
    Route::post('/events/{eventCode}/booths', [ApiController::class, 'storeBooth'])->middleware('auth');
    Route::delete('/events/{eventCode}/booths/{id}', [ApiController::class, 'destroyBooth'])->middleware('auth');
    Route::post('/events/{eventCode}/tags', [ApiController::class, 'storeTag'])->middleware('auth');
    Route::delete('/events/{eventCode}/tags/{id}', [ApiController::class, 'destroyTag'])->middleware('auth');
    Route::post('/events/{eventCode}/frame', [ApiController::class, 'storeFrame'])->middleware('auth');
    Route::get('/events/{eventCode}/frames', [ApiController::class, 'frames'])->middleware('auth');
    Route::post('/events/{eventCode}/frames/{id}/toggle', [ApiController::class, 'toggleFrame'])->middleware('auth');
    Route::delete('/events/{eventCode}/frames/{id}', [ApiController::class, 'destroyFrame'])->middleware('auth');
});
