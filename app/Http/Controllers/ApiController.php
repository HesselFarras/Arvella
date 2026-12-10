<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ApiController extends Controller
{
    public function createDuoRoom(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:40']]);
        $token = Str::random(48);
        $hostKey = Str::random(64);
        DB::table('duo_rooms')->insert(['id' => (string) Str::uuid(), 'token' => $token, 'host_key_hash' => hash('sha256', $hostKey), 'host_name' => $data['name'] ?? 'Guest', 'expires_at' => now()->addHours(2), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['token' => $token, 'host_key' => $hostKey, 'url' => url('/duo/'.$token)], 201);
    }

    public function duoSignal(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['role' => ['required', 'in:host,guest'], 'signal' => ['required', 'array'], 'name' => ['nullable', 'string', 'max:40']]);
        abort_if(strlen(json_encode($data['signal'])) > 65536, 422, 'Signal terlalu besar.');
        abort_unless(isset($data['signal']['type']) && is_string($data['signal']['type']) && in_array($data['signal']['type'], ['offer', 'answer', 'candidate'], true), 422, 'Tipe signal tidak valid.');
        if (in_array($data['signal']['type'], ['offer', 'answer'], true)) {
            abort_unless(isset($data['signal']['description']) && is_array($data['signal']['description']) && in_array($data['signal']['description']['type'] ?? null, ['offer', 'answer'], true) && is_string($data['signal']['description']['sdp'] ?? null), 422, 'Description signal tidak valid.');
        }
        if ($data['signal']['type'] === 'candidate') {
            abort_unless(isset($data['signal']['candidate']) && is_array($data['signal']['candidate']), 422, 'Candidate signal tidak valid.');
        }
        $origin = $request->header('Origin');
        abort_unless($origin === null || parse_url($origin, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST), 403, 'Origin tidak diizinkan.');
        $data['signal']['id'] ??= (string) Str::uuid();
        DB::transaction(function () use ($data, $request, $token): void {
            $room = DB::table('duo_rooms')->where('token', $token)->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            if ($data['role'] === 'host') {
                $key = $request->header('X-Duo-Host-Key');
                abort_unless($key && hash_equals($room->host_key_hash, hash('sha256', $key)), 403, 'Host key tidak valid.');
            }
            $column = $data['role'] === 'host' ? 'host_signal' : 'guest_signal';
            $name = $data['role'] === 'host' ? 'host_name' : 'guest_name';
            $signals = $room->{$column} ? json_decode($room->{$column}, true) : [];
            if (! is_array($signals) || array_is_list($signals) === false) {
                $signals = [$signals];
            }
            $signals[] = $data['signal'];
            DB::table('duo_rooms')->where('id', $room->id)->update([$column => json_encode(array_slice($signals, -50)), $name => $data['name'] ?? 'Guest', 'updated_at' => now()]);
        });

        return response()->json(['ok' => true, 'signal_id' => $data['signal']['id']]);
    }

    public function duoState(string $token): JsonResponse
    {
        $room = DB::table('duo_rooms')->where('token', $token)->where('expires_at', '>', now())->firstOrFail();

        return response()->json(['host_name' => $room->host_name, 'guest_name' => $room->guest_name, 'host_signal' => $room->host_signal ? (json_decode($room->host_signal, true)[0] ?? null) : null, 'guest_signal' => $room->guest_signal ? (json_decode($room->guest_signal, true)[0] ?? null) : null, 'host_signals' => $room->host_signal ? json_decode($room->host_signal, true) : [], 'guest_signals' => $room->guest_signal ? json_decode($room->guest_signal, true) : []]);
    }

    public function reportDuo(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'reporter_name' => ['nullable', 'string', 'max:40']]);
        DB::table('duo_rooms')->where('token', $token)->where('expires_at', '>', now())->firstOrFail();
        DB::table('duo_reports')->insert(['room_token' => $token, 'reason' => $data['reason'], 'reporter_name' => $data['reporter_name'] ?? null, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['reported' => true], 201);
    }

    public function leaveDuo(Request $request, string $token): JsonResponse
    {
        $room = DB::table('duo_rooms')->where('token', $token)->firstOrFail();
        $key = $request->header('X-Duo-Host-Key');
        abort_unless($key && hash_equals($room->host_key_hash, hash('sha256', $key)), 403, 'Host key tidak valid.');
        DB::table('duo_rooms')->where('id', $room->id)->delete();

        return response()->json(['left' => true]);
    }

    public function defaultEvent(): JsonResponse
    {
        $event = DB::table('events')->where('status', 'live')->where(function ($query) {
            $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
        })->where(function ($query) {
            $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
        })->orderByDesc('created_at')->first();
        if (! $event) {
            return $this->bootstrap('demo');
        }

        return response()->json($this->publicEvent($event));
    }

    public function frame(string $id)
    {
        $frame = DB::table('event_frames')->where('id', $id)->where('is_active', true)->firstOrFail();
        $disk = $this->disk();
        abort_unless(Storage::disk($disk)->exists($frame->storage_path), 404, 'Frame tidak ditemukan.');

        return Storage::disk($disk)->response($frame->storage_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function bootstrap(string $code): JsonResponse
    {
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($code)])->first();
        if (! $event && $code === 'demo') {
            $org = (string) Str::uuid();
            $id = (string) Str::uuid();
            DB::table('organizations')->insert(['id' => $org, 'name' => 'Arvella Demo', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('events')->insert(['id' => $id, 'org_id' => $org, 'name' => 'Founders Gathering', 'event_code' => 'demo', 'status' => 'live', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);
            foreach (['Teknologi', 'Desain', 'Musik', 'Bisnis', 'Kuliner', 'Seni'] as $tag) {
                DB::table('interest_tags')->insert(['event_id' => $id, 'tag_name' => $tag]);
            }
            $event = DB::table('events')->find($id);
        }
        if ($event && $code === 'demo' && ($event->status !== 'live' || ($event->ends_at && now()->greaterThan($event->ends_at)))) {
            DB::table('events')->where('id', $event->id)->update(['status' => 'live', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addYear(), 'updated_at' => now()]);
            $event = DB::table('events')->find($event->id);
        }
        abort_unless($event, 404, 'Event tidak ditemukan.');

        return response()->json($this->publicEvent($event));
    }

    private function publicEvent(object $event): array
    {
        return [
            'event' => collect($event)->only(['id', 'name', 'event_code', 'status', 'starts_at', 'ends_at', 'live_match_enabled', 'print_limit_per_guest']),
            'tags' => DB::table('interest_tags')->where('event_id', $event->id)->orderBy('tag_name')->get(['id', 'tag_name']),
            'frames' => DB::table('event_frames')->where('event_id', $event->id)->where('is_active', true)->get(['id', 'name', 'sponsor_name']),
        ];
    }

    public function session(Request $request, string $code): JsonResponse
    {
        $normalized = mb_strtolower($code);
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [$normalized])->firstOrFail();
        abort_unless($normalized === 'demo' || $event->status === 'live', 404, 'Event tidak ditemukan.');
        if ($normalized === 'demo' && ($event->status !== 'live' || ($event->ends_at && now()->greaterThan($event->ends_at)))) {
            DB::table('events')->where('id', $event->id)->update(['status' => 'live', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addYear(), 'updated_at' => now()]);
            $event = DB::table('events')->find($event->id);
        }
        abort_if($normalized !== 'demo' && (($event->starts_at && now()->lessThan($event->starts_at)) || ($event->ends_at && now()->greaterThan($event->ends_at))), 403, 'Event belum dibuka atau sudah selesai.');
        $boothId = null;
        if ($boothCode = $request->input('booth_code')) {
            $booth = DB::table('booths')->where('event_id', $event->id)->where('qr_code', $boothCode)->first();
            abort_unless($booth, 422, 'Booth tidak valid.');
            $boothId = $booth->id;
        }
        $id = (string) Str::uuid();
        $token = Str::random(64);
        $keep = $request->boolean('consent_retention');
        $expires = $keep
            ? now()->addDays(max(1, (int) $event->retention_days))
            : ($event->ends_at ?: now()->addDay());
        DB::table('guest_sessions')->insert(['id' => $id, 'session_token_hash' => hash('sha256', $token), 'event_id' => $event->id, 'booth_id' => $boothId, 'consent_public_display' => $request->boolean('consent_public_display'), 'consent_retention' => $keep, 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['session_id' => $id, 'session_token' => $token, 'event' => collect($event)->only(['id', 'name', 'event_code', 'status', 'live_match_enabled', 'print_limit_per_guest'])]);
    }

    public function photo(Request $request, string $id): JsonResponse
    {
        $guest = $this->sessionOwner($request, $id);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120']]);
        abort_if($guest->expires_at && now()->greaterThan($guest->expires_at), 410, 'Sesi sudah kedaluwarsa.');
        abort_if($guest->photo_attempts >= 5, 429, 'Batas upload foto sesi tercapai.');

        $file = $request->file('photo');
        $hash = hash_file('sha256', $file->getRealPath());
        $disk = $this->disk();
        $path = $file->storeAs('photos', $id.'-'.$hash.'.'.$file->extension(), $disk);
        if ($guest->photo_url && $guest->photo_url !== $path) {
            Storage::disk($disk)->delete($guest->photo_url);
        }
        $frameId = $request->header('X-Frame-Id');
        if ($frameId) {
            $frame = DB::table('event_frames')->where('id', $frameId)->where('event_id', $guest->event_id)->where('is_active', true)->first();
            abort_unless($frame, 422, 'Frame tidak valid.');
            DB::table('event_frames')->where('id', $frame->id)->increment('usage_count');
        }
        DB::table('guest_sessions')->where('id', $id)->update([
            'photo_url' => $path,
            'frame_id' => $frameId,
            'photo_attempts' => $guest->photo_attempts + 1,
            'photo_uploaded_at' => now(),
            'photo_sha256' => $hash,
            'updated_at' => now(),
        ]);

        return response()->json(['photo_url' => URL::temporarySignedRoute('sessions.photo', now()->addMinutes(30), ['sessionId' => $id])]);
    }

    public function showPhoto(string $id)
    {
        $guest = DB::table('guest_sessions')->where('id', $id)->firstOrFail();
        abort_if($guest->expires_at && now()->greaterThan($guest->expires_at), 410, 'Foto sudah kedaluwarsa.');
        $disk = $this->disk();
        abort_unless($guest->photo_url && Storage::disk($disk)->exists($guest->photo_url), 404, 'Foto tidak ditemukan.');

        return Storage::disk($disk)->response($guest->photo_url, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function destroySession(Request $request, string $id): JsonResponse
    {
        $guest = $this->sessionOwner($request, $id);
        if ($guest->photo_url) {
            Storage::disk($this->disk())->delete($guest->photo_url);
        }
        DB::table('guest_sessions')->where('id', $id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function interests(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['tag_ids' => ['required', 'array', 'min:1', 'max:3'], 'tag_ids.*' => ['integer']]);
        $guest = $this->sessionOwner($request, $id);
        $this->openSession($guest);
        $valid = DB::table('interest_tags')->where('event_id', $guest->event_id)->whereIn('id', $data['tag_ids'])->pluck('id');
        abort_if($valid->count() !== count($data['tag_ids']), 422, 'Tag tidak valid.');
        DB::table('guest_interests')->where('guest_id', $id)->delete();
        DB::table('guest_interests')->insert($valid->map(fn ($tag) => ['guest_id' => $id, 'tag_id' => $tag])->all());
        $matches = $this->matches($id);

        return response()->json(['match' => $matches[0] ?? null, 'matches' => $matches, 'pioneer' => $matches === []]);
    }

    private function matches(string $id): array
    {
        $guest = DB::table('guest_sessions')->find($id);
        $event = DB::table('events')->find($guest->event_id);
        if (! $event->live_match_enabled) {
            return [];
        }
        $mine = DB::table('guest_interests')->where('guest_id', $id)->pluck('tag_id');
        $cutoff = now()->subHours(2);
        $candidates = DB::table('guest_sessions')->where('event_id', $guest->event_id)
            ->where('id', '!=', $id)->where('consent_public_display', true)
            ->where('created_at', '>=', $cutoff)->where('expires_at', '>=', now())->get();
        $results = [];
        foreach ($candidates as $candidate) {
            $other = DB::table('guest_interests')->where('guest_id', $candidate->id)->pluck('tag_id');
            $shared = $mine->intersect($other);
            if ($shared->isEmpty()) {
                continue;
            }
            $union = $mine->merge($other)->unique()->count();
            $a = min($id, $candidate->id);
            $b = max($id, $candidate->id);
            $exists = DB::table('match_logs')->where('event_id', $guest->event_id)->where('guest_a', $a)->where('guest_b', $b)->exists();
            if (! $exists) {
                DB::table('match_logs')->insert(['id' => (string) Str::uuid(), 'event_id' => $guest->event_id, 'guest_a' => $a, 'guest_b' => $b, 'shared_tag_count' => $shared->count(), 'matched_at' => now()]);
            }
            $results[] = ['guest_id' => $candidate->id, 'shared_tag_count' => $shared->count(), 'score' => round($shared->count() / $union, 2)];
        }
        usort($results, fn (array $a, array $b) => [$b['shared_tag_count'], $b['score']] <=> [$a['shared_tag_count'], $a['score']]);

        return array_slice($results, 0, 3);
    }

    public function print(Request $request, string $id): JsonResponse
    {
        $guest = $this->sessionOwner($request, $id);
        $event = DB::table('events')->find($guest->event_id);
        $this->openSession($guest);
        abort_if(! $guest->photo_url, 422, 'Ambil foto terlebih dahulu.');
        $key = $request->header('Idempotency-Key');
        abort_unless($key && preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key), 422, 'Idempotency-Key wajib.');
        if ($existing = DB::table('print_jobs')->where('idempotency_key', $key)->first()) {
            abort_unless($existing->guest_id === $id, 409, 'Idempotency-Key sudah dipakai sesi lain.');

            return response()->json(['job_id' => $existing->id, 'status' => $existing->status, 'fallback' => ! $request->boolean('bluetooth_supported')]);
        }
        $job = (string) Str::uuid();
        try {
            DB::transaction(function () use ($id, $event, $key, $job): void {
                $used = DB::table('print_jobs')->where('guest_id', $id)->whereIn('status', ['queued', 'printing', 'done'])->lockForUpdate()->count();
                abort_if($used >= $event->print_limit_per_guest, 422, 'Batas cetak sesi tercapai.');
                DB::table('print_jobs')->insert(['id' => $job, 'event_id' => $event->id, 'guest_id' => $id, 'idempotency_key' => $key, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            $existing = DB::table('print_jobs')->where('idempotency_key', $key)->firstOrFail();
            abort_unless($existing->guest_id === $id, 409, 'Idempotency-Key sudah dipakai sesi lain.');

            return response()->json(['job_id' => $existing->id, 'status' => $existing->status, 'fallback' => ! $request->boolean('bluetooth_supported')]);
        }

        return response()->json(['job_id' => $job, 'status' => 'queued', 'fallback' => ! $request->boolean('bluetooth_supported')]);
    }

    public function createEvent(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'event_code' => ['required', 'alpha_dash', 'min:3', 'max:40', 'unique:events,event_code']]);
        $data['event_code'] = strtolower($data['event_code']);
        $org = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $org, 'name' => auth()->user()->name, 'created_at' => now(), 'updated_at' => now()]);
        $id = (string) Str::uuid();
        DB::table('events')->insert(['id' => $id, 'org_id' => $org, 'owner_id' => auth()->id(), 'name' => $data['name'], 'event_code' => strtolower($data['event_code']), 'status' => 'draft', 'retention_days' => 7, 'print_limit_per_guest' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['event_code' => strtolower($data['event_code']), 'id' => $id], 201);
    }

    public function updateEvent(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        abort_unless(auth()->check() && $event->owner_id === auth()->id(), 403, 'Tidak berwenang mengubah event ini.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'status' => ['required', 'in:draft,live,ended,archived'],
            'print_limit_per_guest' => ['required', 'integer', 'min:1', 'max:10'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'live_match_enabled' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
        DB::table('events')->where('id', $event->id)->update([...$data, 'updated_at' => now()]);

        return response()->json(['updated' => true]);
    }

    public function events(): JsonResponse
    {
        abort_unless(auth()->check(), 403);

        $query = DB::table('events')->orderByDesc('created_at');
        if (auth()->user()->role !== 'admin') {
            $query->where('owner_id', auth()->id());
        }

        return response()->json($query->get(['id', 'name', 'event_code', 'status', 'starts_at', 'ends_at', 'live_match_enabled']));
    }

    public function reports(): JsonResponse
    {
        abort_unless(auth()->check() && auth()->user()->role === 'admin', 403, 'Akses moderation ditolak.');

        return response()->json(DB::table('duo_reports')->latest()->limit(100)->get());
    }

    public function destroyReport(int $id): JsonResponse
    {
        abort_unless(auth()->check() && auth()->user()->role === 'admin', 403, 'Akses moderation ditolak.');
        DB::table('duo_reports')->where('id', $id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function qr(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $url = url('/event/'.$event->event_code);

        return response()->json(['event_code' => $event->event_code, 'url' => $url, 'qr_url' => 'https://api.qrserver.com/v1/create-qr-code/?size=600x600&data='.urlencode($url)]);
    }

    public function booths(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);

        return response()->json(DB::table('booths')->where('event_id', $event->id)->orderBy('name')->get());
    }

    public function storeBooth(Request $request, string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $id = (string) Str::uuid();
        $qr = Str::lower(Str::random(8));
        DB::table('booths')->insert(['id' => $id, 'event_id' => $event->id, 'name' => $data['name'], 'qr_code' => $qr, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'qr_code' => $qr, 'url' => url("/event/{$code}?booth={$qr}")]);
    }

    public function destroyBooth(string $code, string $id): JsonResponse
    {
        $event = $this->ownedEvent($code);
        DB::table('booths')->where('event_id', $event->id)->where('id', $id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeTag(Request $request, string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        abort_if(DB::table('interest_tags')->where('event_id', $event->id)->count() >= 20, 422, 'Maksimal 20 tag.');
        $data = $request->validate(['tag_name' => ['required', 'string', 'max:40']]);
        $name = trim($data['tag_name']);
        abort_if($name === '', 422, 'Nama tag kosong.');
        abort_if(DB::table('interest_tags')->where('event_id', $event->id)->whereRaw('lower(tag_name) = ?', [mb_strtolower($name)])->exists(), 422, 'Tag sudah ada.');
        DB::table('interest_tags')->insert(['event_id' => $event->id, 'tag_name' => $name]);

        return response()->json(['created' => true]);
    }

    public function destroyTag(string $code, int $id): JsonResponse
    {
        $event = $this->ownedEvent($code);
        DB::table('interest_tags')->where('event_id', $event->id)->where('id', $id)->delete();

        return response()->json(['deleted' => true]);
    }

    public function storeFrame(Request $request, string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $data = $request->validate(['name' => ['nullable', 'string', 'max:80'], 'sponsor_name' => ['nullable', 'string', 'max:100'], 'frame' => ['required', 'image', 'mimes:png', 'max:2048']]);
        $path = $request->file('frame')->store('frames', $this->disk());
        $id = (string) Str::uuid();
        DB::table('event_frames')->insert(['id' => $id, 'event_id' => $event->id, 'name' => $data['name'] ?? 'Frame '.now()->format('Y-m-d'), 'sponsor_name' => $data['sponsor_name'] ?? null, 'storage_path' => $path, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'created' => true], 201);
    }

    public function frames(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);

        return response()->json(DB::table('event_frames')->where('event_id', $event->id)->orderByDesc('created_at')->get(['id', 'name', 'sponsor_name', 'is_active', 'usage_count']));
    }

    public function toggleFrame(string $code, string $id): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $frame = DB::table('event_frames')->where('event_id', $event->id)->where('id', $id)->firstOrFail();
        DB::table('event_frames')->where('id', $frame->id)->update(['is_active' => ! $frame->is_active, 'updated_at' => now()]);

        return response()->json(['is_active' => ! $frame->is_active]);
    }

    public function destroyFrame(string $code, string $id): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $frame = DB::table('event_frames')->where('event_id', $event->id)->where('id', $id)->first();
        if ($frame) {
            Storage::disk($this->disk())->delete($frame->storage_path);
            DB::table('event_frames')->where('id', $frame->id)->delete();
        }

        return response()->json(['deleted' => true]);
    }

    private function sessionOwner(Request $request, string $id): object
    {
        $guest = DB::table('guest_sessions')->where('id', $id)->firstOrFail();
        $token = $request->header('X-Session-Token');
        abort_unless($token && $guest->session_token_hash && hash_equals($guest->session_token_hash, hash('sha256', $token)), 403, 'Token sesi tidak valid.');

        return $guest;
    }

    private function openSession(object $guest): void
    {
        abort_if($guest->expires_at && now()->greaterThan($guest->expires_at), 410, 'Sesi sudah kedaluwarsa.');
    }

    private function ownedEvent(string $code): object
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        abort_unless(auth()->check() && in_array(auth()->user()->role, ['admin', 'organizer'], true) && $event->owner_id === auth()->id(), 403, 'Tidak berwenang mengakses event ini.');

        return $event;
    }

    public function printQueue(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($code)])->firstOrFail();
        $user = auth()->user();
        abort_unless($user && (in_array($user->role, ['admin', 'operator'], true) || ($user->role === 'organizer' && $event->owner_id === $user->id)), 403, 'Akses print queue ditolak.');
        $history = $request->boolean('history');
        $jobs = DB::table('print_jobs')->where('print_jobs.event_id', $event->id)
            ->whereIn('print_jobs.status', $history ? ['done', 'failed'] : ['queued', 'printing'])
            ->orderBy('print_jobs.created_at', $history ? 'desc' : 'asc')
            ->limit($history ? 20 : 100)
            ->get(['print_jobs.id', 'print_jobs.guest_id', 'print_jobs.status', 'print_jobs.attempts', 'print_jobs.error_message', 'print_jobs.created_at']);

        return response()->json($jobs->map(function ($job) {
            $job->photo_url = URL::temporarySignedRoute('sessions.photo', now()->addMinutes(30), ['sessionId' => $job->guest_id]);
            unset($job->guest_id);

            return $job;
        }));
    }

    public function claimPrintJob(string $id): JsonResponse
    {
        $job = DB::table('print_jobs')->where('id', $id)->firstOrFail();
        $event = DB::table('events')->where('id', $job->event_id)->firstOrFail();
        abort_unless(auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')), 403, 'Akses print job ditolak.');
        $updated = DB::table('print_jobs')->where('id', $id)->where('status', 'queued')->update(['status' => 'printing', 'attempts' => DB::raw('attempts + 1'), 'claimed_by' => auth()->id(), 'claimed_at' => now(), 'updated_at' => now()]);
        abort_if(! $updated, 409, 'Job sudah diambil operator lain.');

        return response()->json(['status' => 'printing']);
    }

    public function completePrintJob(string $id): JsonResponse
    {
        $job = DB::table('print_jobs')->where('id', $id)->firstOrFail();
        $event = DB::table('events')->where('id', $job->event_id)->firstOrFail();
        abort_unless(auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')), 403, 'Akses print job ditolak.');
        abort_unless($job->status === 'printing', 409, 'Job belum diambil.');
        abort_unless($job->claimed_by === auth()->id() || auth()->user()->role === 'admin', 403, 'Job diambil operator lain.');
        $updated = DB::table('print_jobs')->where('id', $id)->where('status', 'printing')
            ->when(auth()->user()->role !== 'admin', fn ($query) => $query->where('claimed_by', auth()->id()))
            ->update(['status' => 'done', 'printed_at' => now(), 'updated_at' => now()]);
        abort_if(! $updated, 409, 'Job sudah berubah.');

        return response()->json(['status' => 'done']);
    }

    public function printStatus(Request $request, string $id): JsonResponse
    {
        $guest = $this->sessionOwner($request, $id);

        return response()->json(DB::table('print_jobs')->where('guest_id', $guest->id)->latest()->limit(5)->get(['id', 'status', 'attempts', 'error_message', 'created_at', 'printed_at']));
    }

    public function failPrintJob(Request $request, string $id): JsonResponse
    {
        $job = DB::table('print_jobs')->where('id', $id)->firstOrFail();
        $event = DB::table('events')->where('id', $job->event_id)->firstOrFail();
        abort_unless(auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')), 403, 'Akses print job ditolak.');
        abort_unless(in_array($job->status, ['printing', 'queued'], true), 409, 'Job tidak dapat digagalkan.');
        abort_unless($job->status === 'queued' || $job->claimed_by === auth()->id() || auth()->user()->role === 'admin', 403, 'Job diambil operator lain.');
        $data = $request->validate(['error_message' => ['required', 'string', 'max:500']]);
        if ($job->status === 'queued') {
            DB::table('print_jobs')->where('id', $id)->update(['status' => 'failed', 'claimed_by' => null, 'claimed_at' => null, 'error_message' => $data['error_message'], 'updated_at' => now()]);

            return response()->json(['status' => 'failed']);
        }
        $attempts = $job->attempts + 1;
        $status = $attempts >= 3 ? 'failed' : 'queued';
        DB::table('print_jobs')->where('id', $id)->update(['status' => $status, 'attempts' => $attempts, 'claimed_by' => null, 'claimed_at' => null, 'error_message' => $data['error_message'], 'updated_at' => now()]);

        return response()->json(['status' => $status]);
    }

    private function ownedEventById(string $id): object
    {
        $event = DB::table('events')->where('id', $id)->firstOrFail();
        abort_unless(auth()->check() && $event->owner_id === auth()->id(), 403, 'Tidak berwenang mengakses event ini.');

        return $event;
    }

    public function metrics(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $query = fn ($table) => DB::table($table)->where('event_id', $event->id);

        return response()->json(['event' => collect($event)->only(['id', 'name', 'event_code', 'status', 'starts_at', 'ends_at', 'live_match_enabled', 'print_limit_per_guest', 'retention_days']), 'guests' => $query('guest_sessions')->count(), 'photos' => $query('guest_sessions')->whereNotNull('photo_url')->count(), 'matches' => $query('match_logs')->count(), 'prints' => $query('print_jobs')->where('status', 'done')->count(), 'queued_prints' => $query('print_jobs')->where('status', 'queued')->count(), 'frames' => $query('event_frames')->select('name', 'sponsor_name', 'usage_count')->orderByDesc('usage_count')->get()]);
    }

    private function disk(): string
    {
        return config('filesystems.default', 'local');
    }
}
