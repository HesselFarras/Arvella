<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ApiController extends Controller
{
    public function createDuoRoom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:40'],
            'room_code' => ['nullable', 'alpha_num', 'min:4', 'max:12'],
        ]);

        $roomCode = strtoupper($data['room_code'] ?? Str::upper(Str::random(6)));
        abort_if(
            DB::table('duo_rooms')->where('room_code', $roomCode)->where('expires_at', '>', now())->exists(),
            422,
            'Kode room sudah dipakai.'
        );

        $token = Str::random(48);
        $hostKey = Str::random(64);
        $hostName = filled($data['name'] ?? null) ? trim((string) $data['name']) : 'Host';

        DB::table('duo_rooms')->insert([
            'id' => (string) Str::uuid(),
            'token' => $token,
            'room_code' => $roomCode,
            'host_key_hash' => hash('sha256', $hostKey),
            'host_name' => $hostName,
            'status' => 'open',
            'expires_at' => now()->addHours(2),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $baseUrl = rtrim((string) config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        return response()->json([
            'token' => $token,
            'room_code' => $roomCode,
            'host_key' => $hostKey,
            'url' => $baseUrl.'/duo/'.$token.'?guest=1',
        ], 201);
    }

    public function resolveDuoCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_code' => ['required', 'alpha_num', 'min:4', 'max:12'],
        ]);

        $room = DB::table('duo_rooms')
            ->where('room_code', strtoupper($data['room_code']))
            ->where('expires_at', '>', now())
            ->firstOrFail();

        $baseUrl = rtrim((string) config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        return response()->json([
            'url' => $baseUrl.'/duo/'.$room->token.'?guest=1',
        ]);
    }

    public function duoSignal(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'role' => ['nullable', 'in:host,guest'],
            'signal' => ['required', 'array'],
            'name' => ['nullable', 'string', 'max:40'],
            'host_key' => ['nullable', 'string'],
            'guest_key' => ['nullable', 'string'],
        ]);

        $data['role'] ??= ($data['host_key'] ?? null)
            ? 'host'
            : ((($data['guest_key'] ?? null) ? 'guest' : null));

        abort_unless($data['role'], 403, 'Role Duo tidak terdeteksi.');
        abort_if(strlen((string) json_encode($data['signal'])) > 65536, 422, 'Signal terlalu besar.');

        $signalType = $data['signal']['type'] ?? null;
        abort_unless(
            is_string($signalType) && in_array($signalType, ['offer', 'answer', 'candidate', 'shoot-start'], true),
            422,
            'Tipe signal tidak valid.'
        );

        if (in_array($signalType, ['offer', 'answer'], true)) {
            $desc = $data['signal']['description'] ?? null;
            abort_unless(
                is_array($desc)
                && in_array($desc['type'] ?? null, ['offer', 'answer'], true)
                && is_string($desc['sdp'] ?? null),
                422,
                'Description signal tidak valid.'
            );
        }

        if ($signalType === 'candidate') {
            abort_unless(isset($data['signal']['candidate']), 422, 'Candidate signal tidak valid.');
        }

        if ($signalType === 'shoot-start') {
            abort_unless($data['role'] === 'host', 403, 'Hanya host yang dapat memulai sesi foto.');
            abort_unless(is_numeric($data['signal']['startAt'] ?? null), 422, 'Waktu mulai sesi tidak valid.');
            abort_unless(($data['signal']['rounds'] ?? null) === 4, 422, 'Jumlah ronde tidak valid.');
        }

        $origin = $request->header('Origin');
        $expectedHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();
        abort_unless($origin === null || parse_url($origin, PHP_URL_HOST) === $expectedHost, 403, 'Origin tidak diizinkan.');

        $data['signal']['id'] ??= (string) Str::uuid();

        DB::transaction(function () use ($data, $token): void {
            $room = DB::table('duo_rooms')
                ->where('token', $token)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->firstOrFail();

            $updates = ['updated_at' => now()];

            if ($data['role'] === 'host') {
                $key = $data['host_key'] ?? null;
                abort_unless($key && hash_equals($room->host_key_hash, hash('sha256', $key)), 403, 'Host key tidak valid.');
                if (filled($data['name'] ?? null)) {
                    $updates['host_name'] = trim((string) $data['name']);
                }
            } else {
                $key = $data['guest_key'] ?? null;
                abort_unless($key, 403, 'Guest key tidak valid.');

                $guestHash = hash('sha256', $key);
                if (! $room->guest_key_hash) {
                    abort_if($room->status === 'full', 409, 'Ruang sudah penuh.');
                    $updates['guest_key_hash'] = $guestHash;
                    $updates['status'] = 'full';
                } else {
                    abort_unless(hash_equals($room->guest_key_hash, $guestHash), 409, 'Ruang sudah penuh.');
                    if ($room->status !== 'full') {
                        $updates['status'] = 'full';
                    }
                }

                if (filled($data['name'] ?? null)) {
                    $updates['guest_name'] = trim((string) $data['name']);
                } elseif (! $room->guest_name) {
                    $updates['guest_name'] = 'Guest';
                }
            }

            $column = $data['role'] === 'host' ? 'host_signal' : 'guest_signal';
            $decoded = $room->{$column} ? json_decode($room->{$column}, true) : [];
            $signals = is_array($decoded) && array_is_list($decoded) ? $decoded : (is_array($decoded) ? [$decoded] : []);
            $signals[] = $data['signal'];

            $updates[$column] = json_encode(array_slice($signals, -50));

            DB::table('duo_rooms')->where('id', $room->id)->update($updates);
        });

        return response()->json(['ok' => true, 'signal_id' => $data['signal']['id']]);
    }

    public function duoState(string $token): JsonResponse
    {
        $room = DB::table('duo_rooms')
            ->where('token', $token)
            ->where('expires_at', '>', now())
            ->firstOrFail();

        $hostSignals = $room->host_signal ? json_decode($room->host_signal, true) : [];
        $guestSignals = $room->guest_signal ? json_decode($room->guest_signal, true) : [];

        return response()->json([
            'status' => $room->status,
            'host_name' => $room->host_name,
            'guest_name' => $room->guest_name,
            'host_signals' => is_array($hostSignals) ? $hostSignals : [],
            'guest_signals' => is_array($guestSignals) ? $guestSignals : [],
        ]);
    }

    public function reportDuo(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'in:harassment,nudity,spam,underage,other'],
            'reporter_name' => ['nullable', 'string', 'max:40'],
        ]);

        DB::table('duo_rooms')->where('token', $token)->where('expires_at', '>', now())->firstOrFail();

        DB::table('duo_reports')->insert([
            'room_token' => $token,
            'reason' => $data['reason'],
            'reason_code' => $data['reason'],
            'reporter_name' => $data['reporter_name'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['reported' => true], 201);
    }

    public function blockDuo(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:host,guest'],
            'host_key' => ['nullable', 'string'],
            'guest_key' => ['nullable', 'string'],
        ]);

        $room = DB::table('duo_rooms')->where('token', $token)->where('expires_at', '>', now())->firstOrFail();
        $this->authorizeDuoParticipant($room, $data);

        abort_unless($room->host_session_id && $room->guest_session_id, 409, 'Room ini tidak memiliki pasangan Radar terverifikasi; blokir persisten tidak dapat dicatat.');

        $eventIds = DB::table('guest_sessions')->whereIn('id', [$room->host_session_id, $room->guest_session_id])->pluck('event_id')->unique();
        abort_unless($eventIds->count() === 1, 409, 'Peserta room tidak berada pada event yang sama.');

        $a = min($room->host_session_id, $room->guest_session_id);
        $b = max($room->host_session_id, $room->guest_session_id);
        $blockedBy = $data['role'] === 'host' ? $room->host_session_id : $room->guest_session_id;
        $eventId = $eventIds->first();

        DB::transaction(function () use ($room, $a, $b, $blockedBy, $eventId): void {
            DB::table('event_guest_blocks')->insertOrIgnore([
                'event_id' => $eventId,
                'guest_a' => $a,
                'guest_b' => $b,
                'blocked_by' => $blockedBy,
                'room_id' => $room->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('duo_rooms')->where('id', $room->id)->delete();
        });

        return response()->json(['blocked' => true, 'room_closed' => true]);
    }

    public function leaveDuo(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'role' => ['nullable', 'in:host,guest'],
            'host_key' => ['nullable', 'string'],
            'guest_key' => ['nullable', 'string'],
        ]);
        $room = DB::table('duo_rooms')->where('token', $token)->firstOrFail();
        $data['role'] ??= ($data['host_key'] ?? null) ? 'host' : 'guest';
        $this->authorizeDuoParticipant($room, $data);

        DB::table('duo_rooms')->where('id', $room->id)->delete();

        return response()->json(['left' => true]);
    }

    /**
     * @param  object{host_key_hash: string, guest_key_hash: ?string}  $room
     * @param  array{role: string, host_key?: ?string, guest_key?: ?string}  $data
     */
    private function authorizeDuoParticipant(object $room, array $data): void
    {
        if ($data['role'] === 'host') {
            $key = $data['host_key'] ?? null;
            abort_unless($key && hash_equals($room->host_key_hash, hash('sha256', $key)), 403, 'Host key tidak valid.');

            return;
        }

        $key = $data['guest_key'] ?? null;
        abort_unless($key && $room->guest_key_hash && hash_equals($room->guest_key_hash, hash('sha256', $key)), 403, 'Guest key tidak valid.');
    }

    public function defaultEvent(): JsonResponse
    {
        $event = DB::table('events')
            ->where('status', 'live')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByDesc('created_at')
            ->first();

        if (! $event) {
            return $this->bootstrap('demo');
        }

        return response()->json($this->publicEvent($event));
    }

    public function frame(string $eventCode, string $id)
    {
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($eventCode)])->firstOrFail();
        $frame = DB::table('event_frames')->where('event_id', $event->id)->where('id', $id)->where('is_active', true)->firstOrFail();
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
            DB::table('organizations')->insert([
                'id' => $org,
                'name' => 'Arvella Demo',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('events')->insert([
                'id' => $id,
                'org_id' => $org,
                'name' => 'Founders Gathering',
                'event_code' => 'demo',
                'status' => 'live',
                'starts_at' => now()->subMinute(),
                'ends_at' => now()->addYear(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach (['Teknologi', 'Desain', 'Musik', 'Bisnis', 'Kuliner', 'Seni'] as $tag) {
                DB::table('interest_tags')->insert(['event_id' => $id, 'tag_name' => $tag]);
            }
            $event = DB::table('events')->find($id);
        }

        if ($event && $code === 'demo' && ($event->status !== 'live' || ($event->ends_at && now()->greaterThan($event->ends_at)))) {
            DB::table('events')->where('id', $event->id)->update([
                'status' => 'live',
                'starts_at' => now()->subMinute(),
                'ends_at' => now()->addYear(),
                'updated_at' => now(),
            ]);
            $event = DB::table('events')->find($event->id);
        }

        abort_unless($event, 404, 'Event tidak ditemukan.');

        return response()->json($this->publicEvent($event));
    }

    private function publicEvent(object $event): array
    {
        return [
            'event' => collect($event)->only([
                'id', 'name', 'event_code', 'status', 'starts_at', 'ends_at',
                'live_match_enabled', 'print_limit_per_guest', 'enable_single', 'enable_invite', 'enable_radar',
            ]),
            'tags' => DB::table('interest_tags')->where('event_id', $event->id)->orderBy('tag_name')->get(['id', 'tag_name']),
            'frames' => DB::table('event_frames')->where('event_id', $event->id)->where('is_active', true)->get(['id', 'name', 'sponsor_name'])->map(function (object $frame) use ($event): object {
                $frame->image_url = url('/api/events/'.$event->event_code.'/frames/'.$frame->id.'/image');

                return $frame;
            }),
            'sponsor_logo_url' => $event->sponsor_logo_path ? url('/api/events/'.$event->event_code.'/sponsor-logo') : null,
        ];
    }

    public function session(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', 'in:single,invite,radar_match'],
            'display_name' => ['nullable', 'string', 'max:40'],
            'consent_age' => ['required', 'accepted'],
            'consent_privacy' => ['required', 'accepted'],
        ]);

        $normalized = mb_strtolower($code);
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [$normalized])->firstOrFail();
        abort_unless($normalized === 'demo' || $event->status === 'live', 404, 'Event tidak ditemukan.');

        if ($normalized === 'demo' && ($event->status !== 'live' || ($event->ends_at && now()->greaterThan($event->ends_at)))) {
            DB::table('events')->where('id', $event->id)->update([
                'status' => 'live',
                'starts_at' => now()->subMinute(),
                'ends_at' => now()->addYear(),
                'updated_at' => now(),
            ]);
            $event = DB::table('events')->find($event->id);
        }

        abort_if(
            $normalized !== 'demo'
            && (($event->starts_at && now()->lessThan($event->starts_at)) || ($event->ends_at && now()->greaterThan($event->ends_at))),
            403,
            'Event belum dibuka atau sudah selesai.'
        );

        if (! empty($data['mode'])) {
            $flag = ['single' => 'enable_single', 'invite' => 'enable_invite', 'radar_match' => 'enable_radar'][$data['mode']];
            abort_unless($event->{$flag}, 403, 'Mode tidak aktif untuk event ini.');
        }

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
        $displayName = $data['display_name'] ?? $request->input('display_name', 'Guest');

        DB::table('guest_sessions')->insert([
            'id' => $id,
            'session_token_hash' => hash('sha256', $token),
            'event_id' => $event->id,
            'display_name' => $displayName,
            'booth_id' => $boothId,
            'consent_public_display' => $request->boolean('consent_public_display'),
            'consent_retention' => $keep,
            'expires_at' => $expires,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'session_id' => $id,
            'session_token' => $token,
            'display_name' => $displayName,
            'event' => collect($event)->only([
                'id', 'name', 'event_code', 'status', 'live_match_enabled',
                'print_limit_per_guest', 'enable_single', 'enable_invite', 'enable_radar',
            ]),
        ]);
    }

    public function photo(Request $request, string $id): JsonResponse
    {
        $this->sessionOwner($request, $id);

        abort(410, 'Upload foto dinonaktifkan. Foto diproses lokal di perangkat.');
    }

    public function showPhoto(string $id): JsonResponse
    {
        abort(410, 'Penyimpanan dan penyajian foto dinonaktifkan.');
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

        $valid = DB::table('interest_tags')
            ->where('event_id', $guest->event_id)
            ->whereIn('id', $data['tag_ids'])
            ->pluck('id');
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
        $candidates = DB::table('guest_sessions')
            ->where('event_id', $guest->event_id)
            ->where('id', '!=', $id)
            ->where('consent_public_display', true)
            ->where('created_at', '>=', $cutoff)
            ->where('expires_at', '>=', now())
            ->whereNotIn('id', function ($query) use ($guest): void {
                $query->selectRaw('CASE WHEN guest_a = ? THEN guest_b ELSE guest_a END', [$guest->id])
                    ->from('event_guest_blocks')
                    ->where('event_id', $guest->event_id)
                    ->where(fn ($pair) => $pair->where('guest_a', $guest->id)->orWhere('guest_b', $guest->id));
            })
            ->get();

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

            $exists = DB::table('match_logs')
                ->where('event_id', $guest->event_id)
                ->where('guest_a', $a)
                ->where('guest_b', $b)
                ->exists();

            if (! $exists) {
                $matchId = (string) Str::uuid();
                DB::table('match_logs')->insert([
                    'id' => $matchId,
                    'event_id' => $guest->event_id,
                    'guest_a' => $a,
                    'guest_b' => $b,
                    'shared_tag_count' => $shared->count(),
                    'matched_at' => now(),
                ]);
                $this->recordMatchMetric($guest->event_id, $matchId);
            }

            $results[] = [
                'guest_id' => $candidate->id,
                'shared_tag_count' => $shared->count(),
                'score' => round($shared->count() / $union, 2),
            ];
        }

        usort($results, fn (array $a, array $b) => [$b['shared_tag_count'], $b['score']] <=> [$a['shared_tag_count'], $a['score']]);

        return array_slice($results, 0, 3);
    }

    public function radarCandidates(Request $request): JsonResponse
    {
        $guest = $this->currentGuest($request);
        $this->openSession($guest);

        $cutoff = now()->subHours(2);
        DB::table('match_requests')
            ->where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'responded_at' => now(), 'updated_at' => now()]);

        $candidates = DB::table('guest_sessions')
            ->where('event_id', $guest->event_id)
            ->where('id', '!=', $guest->id)
            ->where('consent_public_display', true)
            ->where('created_at', '>=', $cutoff)
            ->where('expires_at', '>=', now())
            ->whereNotIn('id', function ($query) use ($guest): void {
                $query->selectRaw('CASE WHEN guest_a = ? THEN guest_b ELSE guest_a END', [$guest->id])
                    ->from('event_guest_blocks')
                    ->where('event_id', $guest->event_id)
                    ->where(fn ($pair) => $pair->where('guest_a', $guest->id)->orWhere('guest_b', $guest->id));
            })
            ->get(['id', 'display_name', 'created_at']);

        $results = [];
        foreach ($candidates as $c) {
            $tags = DB::table('guest_interests')
                ->join('interest_tags', 'guest_interests.tag_id', '=', 'interest_tags.id')
                ->where('guest_interests.guest_id', $c->id)
                ->pluck('interest_tags.tag_name')
                ->all();

            $isBusy = DB::table('match_requests')
                ->where(fn ($q) => $q->where('requester_id', $c->id)->orWhere('target_id', $c->id))
                ->where('status', 'pending')
                ->where('expires_at', '>=', now())
                ->exists();

            $results[] = [
                'id' => $c->id,
                'display_name' => $c->display_name ?: 'Pengunjung',
                'interests' => $tags,
                'status' => $isBusy ? 'busy' : 'available',
            ];
        }

        return response()->json(['candidates' => $results]);
    }

    public function sendMatchRequest(Request $request): JsonResponse
    {
        $guest = $this->currentGuest($request);
        $this->openSession($guest);

        $data = $request->validate(['target_id' => ['required', 'string', 'uuid']]);
        abort_if($guest->id === $data['target_id'], 422, 'Tidak dapat meminta diri sendiri.');

        $target = DB::table('guest_sessions')
            ->where('id', $data['target_id'])
            ->where('event_id', $guest->event_id)
            ->where('consent_public_display', true)
            ->where('expires_at', '>=', now())
            ->first();

        abort_unless($target, 404, 'Kandidat tidak ditemukan atau tidak tersedia.');

        $pairA = min($guest->id, $target->id);
        $pairB = max($guest->id, $target->id);
        abort_if(
            DB::table('event_guest_blocks')->where('event_id', $guest->event_id)->where('guest_a', $pairA)->where('guest_b', $pairB)->exists(),
            409,
            'Pasangan ini diblokir untuk event ini.'
        );

        DB::table('match_requests')
            ->where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'responded_at' => now(), 'updated_at' => now()]);

        $activeOutgoing = DB::table('match_requests')
            ->where('requester_id', $guest->id)
            ->where('status', 'pending')
            ->where('expires_at', '>=', now())
            ->exists();

        abort_if($activeOutgoing, 422, 'Anda masih memiliki permintaan keluar aktif.');

        $targetBusy = DB::table('match_requests')
            ->where(fn ($q) => $q->where('requester_id', $target->id)->orWhere('target_id', $target->id))
            ->where('status', 'pending')
            ->where('expires_at', '>=', now())
            ->exists();

        abort_if($targetBusy, 409, 'Kandidat sedang menerima permintaan lain.');

        $inCooldown = DB::table('match_requests')
            ->where('requester_id', $guest->id)
            ->where('target_id', $target->id)
            ->whereIn('status', ['declined', 'expired'])
            ->where('responded_at', '>=', now()->subSeconds(60))
            ->exists();

        abort_if($inCooldown, 429, 'Tunggu jeda 60 detik sebelum meminta kembali ke kandidat ini.');

        $requestId = (string) Str::uuid();
        $expiresAt = now()->addSeconds(20);

        DB::table('match_requests')->insert([
            'id' => $requestId,
            'requester_id' => $guest->id,
            'target_id' => $target->id,
            'scope' => 'event',
            'event_id' => $guest->event_id,
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'request_id' => $requestId,
            'target_id' => $target->id,
            'expires_at' => $expiresAt->toISOString(),
        ], 201);
    }

    public function radarInbox(Request $request): JsonResponse
    {
        $guest = $this->currentGuest($request);
        $this->openSession($guest);

        DB::table('match_requests')
            ->where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'responded_at' => now(), 'updated_at' => now()]);

        $incomingReq = DB::table('match_requests')
            ->where('target_id', $guest->id)
            ->where('status', 'pending')
            ->where('expires_at', '>=', now())
            ->orderByDesc('created_at')
            ->first();

        $incoming = null;
        if ($incomingReq) {
            $requester = DB::table('guest_sessions')->where('id', $incomingReq->requester_id)->first();
            $tags = DB::table('guest_interests')
                ->join('interest_tags', 'guest_interests.tag_id', '=', 'interest_tags.id')
                ->where('guest_interests.guest_id', $incomingReq->requester_id)
                ->pluck('interest_tags.tag_name')
                ->all();

            $incoming = [
                'request_id' => $incomingReq->id,
                'requester_id' => $incomingReq->requester_id,
                'display_name' => $requester ? ($requester->display_name ?: 'Pengunjung') : 'Pengunjung',
                'interests' => $tags,
                'expires_in' => max(0, (int) now()->diffInSeconds($incomingReq->expires_at, false)),
            ];
        }

        $outgoingReq = DB::table('match_requests')
            ->where('requester_id', $guest->id)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->orderByDesc('created_at')
            ->first();

        $outgoing = $outgoingReq ? [
            'request_id' => $outgoingReq->id,
            'target_id' => $outgoingReq->target_id,
            'status' => $outgoingReq->status,
            'room_token' => $outgoingReq->room_token,
        ] : null;

        return response()->json([
            'incoming' => $incoming,
            'outgoing' => $outgoing,
        ]);
    }

    public function respondMatchRequest(Request $request): JsonResponse
    {
        $guest = $this->currentGuest($request);
        $this->openSession($guest);

        $data = $request->validate([
            'request_id' => ['required', 'string', 'uuid'],
            'action' => ['required', 'in:accept,decline'],
        ]);

        $req = DB::table('match_requests')
            ->where('id', $data['request_id'])
            ->where('target_id', $guest->id)
            ->first();

        abort_unless($req, 404, 'Permintaan match tidak ditemukan.');

        if ($req->status !== 'pending' || now()->greaterThan($req->expires_at)) {
            if ($req->status === 'pending') {
                DB::table('match_requests')->where('id', $req->id)->update([
                    'status' => 'expired',
                    'responded_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            abort(410, 'Permintaan sudah kedaluwarsa.');
        }

        if ($data['action'] === 'decline') {
            DB::table('match_requests')->where('id', $req->id)->update([
                'status' => 'declined',
                'responded_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json(['status' => 'declined']);
        }

        $token = Str::random(48);
        $hostKey = Str::random(64);
        $requester = DB::table('guest_sessions')->where('id', $req->requester_id)->first();
        $baseUrl = rtrim((string) config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        DB::transaction(function () use ($req, $guest, $requester, $token, $hostKey): void {
            $pairA = min($req->requester_id, $req->target_id);
            $pairB = max($req->requester_id, $req->target_id);
            abort_if(
                DB::table('event_guest_blocks')->where('event_id', $guest->event_id)->where('guest_a', $pairA)->where('guest_b', $pairB)->exists(),
                409,
                'Pasangan ini diblokir untuk event ini.'
            );

            DB::table('duo_rooms')->insert([
                'id' => (string) Str::uuid(),
                'token' => $token,
                'host_key_hash' => hash('sha256', $hostKey),
                'host_name' => $guest->display_name ?: 'Host',
                'guest_name' => $requester ? ($requester->display_name ?: 'Guest') : 'Guest',
                'status' => 'open',
                'host_session_id' => $guest->id,
                'guest_session_id' => $requester?->id,
                'expires_at' => now()->addHours(2),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('match_requests')->where('id', $req->id)->update([
                'status' => 'accepted',
                'room_token' => $token,
                'responded_at' => now(),
                'updated_at' => now(),
            ]);

            $a = min($req->requester_id, $req->target_id);
            $b = max($req->requester_id, $req->target_id);
            $exists = DB::table('match_logs')
                ->where('event_id', $guest->event_id)
                ->where('guest_a', $a)
                ->where('guest_b', $b)
                ->exists();

            if (! $exists) {
                $matchId = (string) Str::uuid();
                DB::table('match_logs')->insert([
                    'id' => $matchId,
                    'event_id' => $guest->event_id,
                    'guest_a' => $a,
                    'guest_b' => $b,
                    'shared_tag_count' => 1,
                    'matched_at' => now(),
                ]);
                $this->recordMatchMetric($guest->event_id, $matchId);
            }
        });

        return response()->json([
            'status' => 'accepted',
            'room_token' => $token,
            'host_key' => $hostKey,
            'url' => $baseUrl.'/duo/'.$token,
        ]);
    }

    public function cancelMatchRequest(Request $request): JsonResponse
    {
        $guest = $this->currentGuest($request);
        $this->openSession($guest);

        $data = $request->validate(['request_id' => ['required', 'string', 'uuid']]);

        $req = DB::table('match_requests')
            ->where('id', $data['request_id'])
            ->where('requester_id', $guest->id)
            ->where('status', 'pending')
            ->first();

        abort_unless($req, 404, 'Permintaan pending tidak ditemukan.');

        DB::table('match_requests')->where('id', $req->id)->update([
            'status' => 'cancelled',
            'responded_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['cancelled' => true]);
    }

    private function currentGuest(Request $request): object
    {
        $id = $request->header('X-Session-Id')
            ?? $request->input('session_id')
            ?? $request->query('session_id')
            ?? $request->route('sessionId');
        abort_unless($id, 422, 'Session ID wajib.');

        return $this->sessionOwner($request, $id);
    }

    public function print(Request $request, string $id): JsonResponse
    {
        abort(503, 'Cetak dan antrean printer sementara dinonaktifkan.');
    }

    public function createEvent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'event_code' => [
                'required',
                'alpha_dash',
                'min:3',
                'max:40',
                Rule::unique('events', 'event_code')->where(
                    fn ($query) => $query->whereRaw('lower(event_code) = ?', [mb_strtolower((string) $request->input('event_code'))])
                ),
            ],
        ]);

        $slug = strtolower($data['event_code']);
        $org = (string) Str::uuid();
        $id = (string) Str::uuid();

        DB::table('organizations')->insert([
            'id' => $org,
            'name' => auth()->user()->name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('events')->insert([
            'id' => $id,
            'org_id' => $org,
            'owner_id' => auth()->id(),
            'name' => $data['name'],
            'event_code' => $slug,
            'status' => 'draft',
            'retention_days' => 7,
            'print_limit_per_guest' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['event_code' => $slug, 'id' => $id], 201);
    }

    public function updateEvent(Request $request, string $code): JsonResponse
    {
        $event = Event::where('event_code', $code)->firstOrFail();
        Gate::authorize('update', $event);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'status' => ['required', 'in:draft,live,ended,archived'],
            'print_limit_per_guest' => ['required', 'integer', 'min:1', 'max:10'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'live_match_enabled' => ['sometimes', 'boolean'],
            'enable_single' => ['sometimes', 'boolean'],
            'enable_invite' => ['sometimes', 'boolean'],
            'enable_radar' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $modes = [
            'enable_single' => $data['enable_single'] ?? $event->enable_single,
            'enable_invite' => $data['enable_invite'] ?? $event->enable_invite,
            'enable_radar' => $data['enable_radar'] ?? $event->enable_radar,
        ];
        abort_if(! $modes['enable_single'] && ! $modes['enable_invite'] && ! $modes['enable_radar'], 422, 'Minimal satu mode event harus aktif.');

        DB::table('events')->where('id', $event->id)->update([...$data, 'updated_at' => now()]);

        return response()->json(['updated' => true]);
    }

    public function events(): JsonResponse
    {
        abort_unless(auth()->check(), 403);

        return response()->json(
            DB::table('events')
                ->where('owner_id', auth()->id())
                ->orderByDesc('created_at')
                ->get(['id', 'name', 'event_code', 'status', 'starts_at', 'ends_at', 'live_match_enabled'])
        );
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

        return response()->json([
            'event_code' => $event->event_code,
            'url' => url('/event/'.$event->event_code),
        ]);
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

        DB::table('booths')->insert([
            'id' => $id,
            'event_id' => $event->id,
            'name' => $data['name'],
            'qr_code' => $qr,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'id' => $id,
            'qr_code' => $qr,
            'url' => url("/event/{$code}?booth={$qr}"),
        ]);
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
        abort_if(
            DB::table('interest_tags')->where('event_id', $event->id)->whereRaw('lower(tag_name) = ?', [mb_strtolower($name)])->exists(),
            422,
            'Tag sudah ada.'
        );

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
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'sponsor_name' => ['nullable', 'string', 'max:100'],
            'frame' => ['required', 'image', 'mimes:png', 'max:5120'],
        ]);

        $file = $request->file('frame');
        $size = @getimagesize($file->getRealPath());
        abort_unless($size && $size[2] === IMAGETYPE_PNG, 422, 'Frame harus PNG valid.');
        [$width, $height] = $size;
        abort_if(max($width, $height) < 600 || max($width, $height) > 4000, 422, 'Sisi terpanjang frame harus 600–4000 px.');
        abort_unless($this->pngHasTransparency($file->getRealPath(), $width, $height), 422, 'Frame PNG harus memiliki kanal alpha/area transparan.');

        $path = $file->store('frames', $this->disk());
        $id = (string) Str::uuid();

        DB::table('event_frames')->insert([
            'id' => $id,
            'event_id' => $event->id,
            'name' => $data['name'] ?? 'Frame '.now()->format('Y-m-d'),
            'sponsor_name' => $data['sponsor_name'] ?? null,
            'storage_path' => $path,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id, 'created' => true], 201);
    }

    public function frames(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);

        return response()->json(
            DB::table('event_frames')
                ->where('event_id', $event->id)
                ->orderByDesc('created_at')
                ->get(['id', 'name', 'sponsor_name', 'is_active', 'usage_count'])
        );
    }

    public function toggleFrame(string $code, string $id): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $frame = DB::table('event_frames')->where('event_id', $event->id)->where('id', $id)->firstOrFail();
        $nextActive = ! $frame->is_active;

        DB::table('event_frames')->where('id', $frame->id)->update([
            'is_active' => $nextActive,
            'updated_at' => now(),
        ]);

        return response()->json(['is_active' => $nextActive]);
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

    private function ownedEvent(string $code): Event
    {
        $event = Event::whereRaw('lower(event_code) = ?', [mb_strtolower($code)])->firstOrFail();
        Gate::authorize('view', $event);

        return $event;
    }

    public function printQueue(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($code)])->firstOrFail();
        $user = auth()->user();
        abort_unless(
            $user && (in_array($user->role, ['admin', 'operator'], true) || ($user->role === 'organizer' && $event->owner_id === $user->id)),
            403,
            'Akses print queue ditolak.'
        );

        $history = $request->boolean('history');
        $jobs = DB::table('print_jobs')
            ->where('print_jobs.event_id', $event->id)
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
        abort_unless(
            auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')),
            403,
            'Akses print job ditolak.'
        );

        $updated = DB::table('print_jobs')
            ->where('id', $id)
            ->where('status', 'queued')
            ->update([
                'status' => 'printing',
                'attempts' => DB::raw('attempts + 1'),
                'claimed_by' => auth()->id(),
                'claimed_at' => now(),
                'updated_at' => now(),
            ]);

        abort_if(! $updated, 409, 'Job sudah diambil operator lain.');

        return response()->json(['status' => 'printing']);
    }

    public function completePrintJob(string $id): JsonResponse
    {
        $job = DB::table('print_jobs')->where('id', $id)->firstOrFail();
        $event = DB::table('events')->where('id', $job->event_id)->firstOrFail();
        abort_unless(
            auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')),
            403,
            'Akses print job ditolak.'
        );
        abort_unless($job->status === 'printing', 409, 'Job belum diambil.');
        abort_unless($job->claimed_by === auth()->id() || auth()->user()->role === 'admin', 403, 'Job diambil operator lain.');

        $updated = DB::table('print_jobs')
            ->where('id', $id)
            ->where('status', 'printing')
            ->when(auth()->user()->role !== 'admin', fn ($query) => $query->where('claimed_by', auth()->id()))
            ->update(['status' => 'done', 'printed_at' => now(), 'updated_at' => now()]);

        abort_if(! $updated, 409, 'Job sudah berubah.');

        return response()->json(['status' => 'done']);
    }

    public function printStatus(Request $request, string $id): JsonResponse
    {
        $guest = $this->sessionOwner($request, $id);

        return response()->json(
            DB::table('print_jobs')
                ->where('guest_id', $guest->id)
                ->latest()
                ->limit(5)
                ->get(['id', 'status', 'attempts', 'error_message', 'created_at', 'printed_at'])
        );
    }

    public function failPrintJob(Request $request, string $id): JsonResponse
    {
        $job = DB::table('print_jobs')->where('id', $id)->firstOrFail();
        $event = DB::table('events')->where('id', $job->event_id)->firstOrFail();
        abort_unless(
            auth()->check() && (in_array(auth()->user()->role, ['admin', 'operator'], true) || ($event->owner_id === auth()->id() && auth()->user()->role === 'organizer')),
            403,
            'Akses print job ditolak.'
        );
        abort_unless(in_array($job->status, ['printing', 'queued'], true), 409, 'Job tidak dapat digagalkan.');
        abort_unless($job->status === 'queued' || $job->claimed_by === auth()->id() || auth()->user()->role === 'admin', 403, 'Job diambil operator lain.');

        $data = $request->validate(['error_message' => ['required', 'string', 'max:500']]);

        if ($job->status === 'queued') {
            DB::table('print_jobs')->where('id', $id)->update([
                'status' => 'failed',
                'claimed_by' => null,
                'claimed_at' => null,
                'error_message' => $data['error_message'],
                'updated_at' => now(),
            ]);

            return response()->json(['status' => 'failed']);
        }

        $attempts = $job->attempts + 1;
        $status = $attempts >= 3 ? 'failed' : 'queued';

        DB::table('print_jobs')->where('id', $id)->update([
            'status' => $status,
            'attempts' => $attempts,
            'claimed_by' => null,
            'claimed_at' => null,
            'error_message' => $data['error_message'],
            'updated_at' => now(),
        ]);

        return response()->json(['status' => $status]);
    }

    public function metrics(string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $query = fn ($table) => DB::table($table)->where('event_id', $event->id);
        $metric = fn (string $type) => (int) DB::table('session_metrics')
            ->where('event_id', $event->id)
            ->where('recorded_date', now()->toDateString())
            ->where('metric_type', $type)
            ->sum('metric_count');

        return response()->json([
            'event' => collect($event)->only([
                'id', 'name', 'event_code', 'status', 'starts_at', 'ends_at',
                'live_match_enabled', 'enable_single', 'enable_invite', 'enable_radar',
                'print_limit_per_guest', 'retention_days',
            ]),
            'analytics' => [
                'strip_completed' => $metric('strip_completed'),
                'match_formed' => $metric('match_formed'),
                'strip_downloaded' => $metric('strip_downloaded'),
            ],
            'guests' => $query('guest_sessions')->count(),
            'photos' => $query('guest_sessions')->whereNotNull('photo_url')->count(),
            'matches' => $query('match_logs')->count(),
            'prints' => $query('print_jobs')->where('status', 'done')->count(),
            'queued_prints' => $query('print_jobs')->where('status', 'queued')->count(),
            'frames' => $query('event_frames')->select('name', 'sponsor_name', 'usage_count')->orderByDesc('usage_count')->get(),
        ]);
    }

    public function metric(Request $request): JsonResponse
    {
        $data = $request->validate([
            'metric_type' => ['required', 'in:strip_completed,match_formed,strip_downloaded'],
            'mode' => ['required', 'in:single,invite,radar_match'],
            'event_code' => ['nullable', 'string', 'max:40'],
            'session_id' => ['nullable', 'uuid'],
            'strip_id' => ['nullable', 'string', 'max:60'],
        ]);

        $eventId = null;
        $scope = 'global';

        if (! empty($data['event_code'])) {
            $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($data['event_code'])])->first();
            abort_unless($event, 404, 'Event tidak ditemukan.');
            $eventId = $event->id;
            $scope = 'event';
        }

        if (! empty($data['session_id'])) {
            $guest = $this->sessionOwner($request, $data['session_id']);
            abort_unless($eventId === null || $guest->event_id === $eventId, 422, 'Sesi tidak cocok dengan event.');
            $eventId = $guest->event_id;
            $scope = 'event';
        }

        if ($data['metric_type'] === 'match_formed') {
            abort_if(empty($data['session_id']) || $eventId === null, 422, 'Sesi event wajib untuk metrik match.');
            $match = DB::table('match_logs')
                ->where('event_id', $eventId)
                ->where(fn ($query) => $query->where('guest_a', $data['session_id'])->orWhere('guest_b', $data['session_id']))
                ->orderByDesc('matched_at')
                ->first();
            abort_unless($match, 422, 'Match tidak ditemukan untuk sesi ini.');

            $inserted = DB::table('metric_events')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'dedup_key' => 'match:'.$match->id,
                'created_at' => now(),
            ]);
            if (! $inserted) {
                return response()->json(['recorded' => true, 'duplicate' => true]);
            }

            $this->incrementMetric($eventId, 'event', 'radar_match', 'match_formed');

            return response()->json(['recorded' => true], 201);
        }

        abort_if($eventId !== null && empty($data['session_id']), 422, 'Sesi wajib untuk metrik event.');

        if ($data['metric_type'] === 'strip_completed' && ! empty($data['session_id'])) {
            $dedupKey = 'strip:'.$data['session_id'].(! empty($data['strip_id']) ? ':'.$data['strip_id'] : '');
            $inserted = DB::table('metric_events')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'dedup_key' => mb_substr($dedupKey, 0, 120),
                'created_at' => now(),
            ]);
            if (! $inserted) {
                return response()->json(['recorded' => true, 'duplicate' => true]);
            }
        }

        $this->incrementMetric($eventId, $scope, $data['mode'], $data['metric_type']);

        return response()->json(['recorded' => true], 201);
    }

    public function storeSponsorLogo(Request $request, string $code): JsonResponse
    {
        $event = $this->ownedEvent($code);
        $request->validate(['logo' => ['required', 'image', 'mimes:png,webp', 'max:2048']]);
        $disk = $this->disk();
        $path = $request->file('logo')->store('sponsors', $disk);

        if ($event->sponsor_logo_path) {
            Storage::disk($disk)->delete($event->sponsor_logo_path);
        }

        DB::table('events')->where('id', $event->id)->update([
            'sponsor_logo_path' => $path,
            'updated_at' => now(),
        ]);

        return response()->json(['url' => url('/api/events/'.$event->event_code.'/sponsor-logo')], 201);
    }

    public function sponsorLogo(string $code)
    {
        $event = DB::table('events')->whereRaw('lower(event_code) = ?', [mb_strtolower($code)])->firstOrFail();
        $disk = $this->disk();
        abort_unless($event->sponsor_logo_path && Storage::disk($disk)->exists($event->sponsor_logo_path), 404, 'Logo sponsor tidak ditemukan.');

        return Storage::disk($disk)->response($event->sponsor_logo_path, null, [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    private function pngHasTransparency(string $path, int $width, int $height): bool
    {
        $image = @imagecreatefrompng($path);
        if (! $image) {
            return false;
        }
        if (imagecolortransparent($image) >= 0) {
            imagedestroy($image);

            return true;
        }

        $step = max(1, (int) floor(max($width, $height) / 100));
        $found = false;
        for ($x = 0; $x < $width && ! $found; $x += $step) {
            for ($y = 0; $y < $height; $y += $step) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                    $found = true;
                    break;
                }
            }
        }
        imagedestroy($image);

        return $found;
    }

    private function recordMatchMetric(string $eventId, string $matchId): void
    {
        $inserted = DB::table('metric_events')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'dedup_key' => 'match:'.$matchId,
            'created_at' => now(),
        ]);
        if ($inserted) {
            $this->incrementMetric($eventId, 'event', 'radar_match', 'match_formed');
        }
    }

    private function incrementMetric(?string $eventId, string $scope, string $mode, string $metricType): void
    {
        DB::transaction(function () use ($eventId, $scope, $mode, $metricType): void {
            $query = DB::table('session_metrics')
                ->where('event_id', $eventId)
                ->where('scope', $scope)
                ->where('mode', $mode)
                ->where('metric_type', $metricType)
                ->where('recorded_date', now()->toDateString());
            $row = (clone $query)->lockForUpdate()->first();

            if ($row) {
                DB::table('session_metrics')->where('id', $row->id)->increment('metric_count');
            } else {
                DB::table('session_metrics')->insert([
                    'id' => (string) Str::uuid(),
                    'event_id' => $eventId,
                    'scope' => $scope,
                    'mode' => $mode,
                    'metric_type' => $metricType,
                    'metric_count' => 1,
                    'recorded_date' => now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function disk(): string
    {
        return config('filesystems.default', 'local');
    }
}
