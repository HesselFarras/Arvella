<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApiController extends Controller
{
    public function defaultEvent(): JsonResponse
    {
        $event = DB::table('events')->where('status', 'live')->where(function ($query) { $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()); })->where(function ($query) { $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()); })->orderByDesc('created_at')->first();
        if (! $event) return $this->bootstrap('demo');
        return response()->json(['event' => $event, 'tags' => DB::table('interest_tags')->where('event_id', $event->id)->orderBy('tag_name')->get()]);
    }

    public function bootstrap(string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->first();
        if (! $event && $code === 'demo') {
            $org = (string) Str::uuid(); $id = (string) Str::uuid();
            DB::table('organizations')->insert(['id' => $org, 'name' => 'Arvella Demo', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('events')->insert(['id' => $id, 'org_id' => $org, 'name' => 'Founders Gathering', 'event_code' => 'demo', 'status' => 'live', 'starts_at' => now(), 'ends_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
            foreach (['Teknologi', 'Desain', 'Musik', 'Bisnis', 'Kuliner', 'Seni'] as $tag) DB::table('interest_tags')->insert(['event_id' => $id, 'tag_name' => $tag]);
            $event = DB::table('events')->find($id);
        }
        abort_unless($event, 404, 'Event tidak ditemukan.');
        return response()->json(['event' => $event, 'tags' => DB::table('interest_tags')->where('event_id', $event->id)->orderBy('tag_name')->get()]);
    }

    public function session(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->where('status', 'live')->firstOrFail();
        $id = (string) Str::uuid();
        DB::table('guest_sessions')->insert(['id' => $id, 'event_id' => $event->id, 'consent_public_display' => $request->boolean('consent_public_display'), 'consent_retention' => $request->boolean('consent_retention'), 'expires_at' => $event->ends_at, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['session_id' => $id, 'event' => $event]);
    }

    public function photo(Request $request, string $id): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'max:5120']]);
        DB::table('guest_sessions')->where('id', $id)->firstOrFail();
        $path = $request->file('photo')->store('photos', 'public');
        $url = Storage::disk('public')->url($path);
        DB::table('guest_sessions')->where('id', $id)->update(['photo_url' => $url, 'updated_at' => now()]);
        return response()->json(['photo_url' => $url]);
    }

    public function destroySession(string $id): JsonResponse
    {
        $guest = DB::table('guest_sessions')->where('id', $id)->firstOrFail();
        if ($guest->photo_url) {
            $path = parse_url($guest->photo_url, PHP_URL_PATH);
            Storage::disk('public')->delete(ltrim(str_replace('/storage/', '', $path), '/'));
        }
        DB::table('guest_sessions')->where('id', $id)->delete();
        return response()->json(['deleted' => true]);
    }

    public function interests(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['tag_ids' => ['required', 'array', 'min:1', 'max:3'], 'tag_ids.*' => ['integer']]);
        $guest = DB::table('guest_sessions')->where('id', $id)->firstOrFail();
        $valid = DB::table('interest_tags')->where('event_id', $guest->event_id)->whereIn('id', $data['tag_ids'])->pluck('id');
        abort_if($valid->count() !== count($data['tag_ids']), 422, 'Tag tidak valid.');
        DB::table('guest_interests')->where('guest_id', $id)->delete();
        DB::table('guest_interests')->insert($valid->map(fn ($tag) => ['guest_id' => $id, 'tag_id' => $tag])->all());
        return response()->json(['match' => $this->match($id)]);
    }

    private function match(string $id): ?array
    {
        $guest = DB::table('guest_sessions')->find($id); $mine = DB::table('guest_interests')->where('guest_id', $id)->pluck('tag_id');
        $used = DB::table('match_logs')->where('guest_a', $id)->orWhere('guest_b', $id)->get()->flatMap(fn ($row) => [$row->guest_a, $row->guest_b]);
        foreach (DB::table('guest_sessions')->where('event_id', $guest->event_id)->where('id', '!=', $id)->whereNotIn('id', $used)->get() as $candidate) {
            $other = DB::table('guest_interests')->where('guest_id', $candidate->id)->pluck('tag_id'); $shared = $mine->intersect($other);
            if ($shared->isEmpty()) continue;
            $a = min($id, $candidate->id); $b = max($id, $candidate->id);
            DB::table('match_logs')->insert(['id' => (string) Str::uuid(), 'event_id' => $guest->event_id, 'guest_a' => $a, 'guest_b' => $b, 'shared_tag_count' => $shared->count(), 'matched_at' => now()]);
            return ['guest_id' => $candidate->id, 'shared_tag_count' => $shared->count(), 'score' => round($shared->count() / $mine->merge($other)->unique()->count(), 2)];
        }
        return null;
    }

    public function print(Request $request, string $id): JsonResponse
    {
        $guest = DB::table('guest_sessions')->where('id', $id)->firstOrFail(); $event = DB::table('events')->find($guest->event_id);
        abort_if(DB::table('print_jobs')->where('guest_id', $id)->whereIn('status', ['queued', 'printing', 'done'])->count() >= $event->print_limit_per_guest, 422, 'Batas cetak sesi tercapai.');
        $job = (string) Str::uuid(); DB::table('print_jobs')->insert(['id' => $job, 'event_id' => $event->id, 'guest_id' => $id, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['job_id' => $job, 'status' => 'queued', 'fallback' => ! $request->boolean('bluetooth_supported')]);
    }

    public function updateEvent(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'status' => ['required', 'in:draft,live,ended,archived'], 'print_limit_per_guest' => ['required', 'integer', 'min:1', 'max:10'], 'retention_days' => ['required', 'integer', 'min:1', 'max:365']]);
        DB::table('events')->where('event_code', $code)->update([...$data, 'updated_at' => now()]);
        return response()->json(['updated' => true]);
    }

    public function booths(string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        return response()->json(DB::table('booths')->where('event_id', $event->id)->orderBy('name')->get());
    }

    public function storeBooth(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $id = (string) Str::uuid(); $qr = Str::lower(Str::random(8));
        DB::table('booths')->insert(['id' => $id, 'event_id' => $event->id, 'name' => $data['name'], 'qr_code' => $qr, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'qr_code' => $qr, 'url' => url("/event/{$code}?booth={$qr}")]);
    }

    public function storeTag(Request $request, string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        abort_if(DB::table('interest_tags')->where('event_id', $event->id)->count() >= 20, 422, 'Maksimal 20 tag.');
        $data = $request->validate(['tag_name' => ['required', 'string', 'max:40']]);
        DB::table('interest_tags')->insert(['event_id' => $event->id, 'tag_name' => $data['tag_name']]);
        return response()->json(['created' => true]);
    }

    public function destroyTag(string $code, int $id): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail();
        DB::table('interest_tags')->where('event_id', $event->id)->where('id', $id)->delete();
        return response()->json(['deleted' => true]);
    }

    public function storeFrame(Request $request, string $code): JsonResponse
    {
        $request->validate(['frame' => ['required', 'image', 'mimes:png', 'max:2048']]);
        $path = $request->file('frame')->store('frames', 'public');
        $url = Storage::disk('public')->url($path);
        DB::table('events')->where('event_code', $code)->update(['frame_url' => $url, 'updated_at' => now()]);
        return response()->json(['frame_url' => $url]);
    }

    public function metrics(string $code): JsonResponse
    {
        $event = DB::table('events')->where('event_code', $code)->firstOrFail(); $query = fn ($table) => DB::table($table)->where('event_id', $event->id);
        return response()->json(['event' => $event, 'guests' => $query('guest_sessions')->count(), 'photos' => $query('guest_sessions')->whereNotNull('photo_url')->count(), 'matches' => $query('match_logs')->count(), 'prints' => $query('print_jobs')->where('status', 'done')->count(), 'queued_prints' => $query('print_jobs')->where('status', 'queued')->count()]);
    }
}
