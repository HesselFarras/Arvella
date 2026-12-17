<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_requires_accepted_age_and_privacy_consent(): void
    {
        $this->getJson('/api/events/demo');

        $this->postJson('/api/events/demo/sessions', [])->assertUnprocessable()->assertJsonValidationErrors(['consent_age', 'consent_privacy']);
        $this->postJson('/api/events/demo/sessions', ['consent_age' => false, 'consent_privacy' => true])->assertUnprocessable()->assertJsonValidationErrors(['consent_age']);
        $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => false])->assertUnprocessable()->assertJsonValidationErrors(['consent_privacy']);
        $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true])->assertOk();
    }

    public function test_guest_can_join_event_choose_interests_and_view_metrics(): void
    {
        $event = $this->getJson('/api/events/demo')->assertOk()->json();
        $this->assertSame('Founders Gathering', $event['event']['name']);

        $sessionResponse = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true,
            'consent_public_display' => false,
            'consent_retention' => false,
        ])->assertOk();
        $session = $sessionResponse->json('session_id');
        $token = $sessionResponse->json('session_token');

        $tag = $event['tags'][0]['id'];
        $this->withHeader('X-Session-Token', $token)->postJson("/api/sessions/{$session}/interests", ['tag_ids' => [$tag]])->assertOk()->assertJsonPath('match', null);
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $metrics = $this->getJson('/api/events/demo/metrics')->assertForbidden()->json();

        $this->assertSame(1, DB::table('guest_sessions')->count());
        $this->assertSame(0, DB::table('guest_sessions')->whereNotNull('photo_url')->count());
        $this->withHeader('X-Session-Token', $token)->deleteJson("/api/sessions/{$session}")->assertOk()->assertJson(['deleted' => true]);
        $this->assertDatabaseMissing('guest_sessions', ['id' => $session]);
    }

    public function test_event_code_uniqueness_is_case_insensitive(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $this->postJson('/api/events', ['name' => 'Case Event', 'event_code' => 'Case-Event'])->assertCreated();
        $this->postJson('/api/events', ['name' => 'Duplicate Case Event', 'event_code' => 'case-event'])->assertUnprocessable();
    }

    public function test_dashboard_rejects_unauthorized_owner(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $event = $this->postJson('/api/events', ['name' => 'Owned Event', 'event_code' => 'owned-event'])->json('event_code');
        $this->post('/logout');
        User::factory()->create(['email' => 'other@example.com']);
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'password']);
        $this->get('/dashboard/'.$event)->assertForbidden();
    }

    public function test_duo_room_can_be_created_read_and_deleted(): void
    {
        $room = $this->postJson('/api/duo/rooms', ['name' => 'A'])->assertCreated()->json();
        $token = $room['token'];
        $this->postJson('/api/duo/'.$token.'/signal', ['role' => 'host', 'name' => 'A', 'host_key' => $room['host_key'], 'signal' => ['type' => 'offer', 'description' => ['type' => 'offer', 'sdp' => 'v=0']]])->assertOk()->assertJsonStructure(['signal_id']);
        $this->getJson('/api/duo/'.$token.'/state')->assertOk()->assertJsonPath('host_signals.0.type', 'offer')->assertJsonPath('host_signals.0.id', fn ($id) => is_string($id));
        $this->deleteJson('/api/duo/'.$token, ['host_key' => $room['host_key']])->assertOk()->assertJson(['left' => true]);
        $this->getJson('/api/duo/'.$token.'/state')->assertNotFound();
    }

    public function test_duo_room_code_resolves_to_guest_url(): void
    {
        $room = $this->postJson('/api/duo/rooms', ['name' => 'A', 'room_code' => 'KOPI27'])->assertCreated()->json();

        $this->postJson('/api/duo/rooms/resolve', ['room_code' => 'kopi27'])
            ->assertOk()
            ->assertJsonPath('url', fn (string $url): bool => str_contains($url, '/duo/'.$room['token'].'?guest=1'));
        $this->postJson('/api/duo/rooms/resolve', ['room_code' => 'INVALID'])->assertNotFound();
    }

    public function test_expired_duo_room_code_cannot_resolve(): void
    {
        DB::table('duo_rooms')->insert(['id' => (string) Str::uuid(), 'token' => str_repeat('b', 48), 'room_code' => 'EXPIRED', 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/duo/rooms/resolve', ['room_code' => 'EXPIRED'])->assertNotFound();
    }

    public function test_duo_signal_infers_host_role_from_host_key(): void
    {
        $room = $this->postJson('/api/duo/rooms')->assertCreated()->json();

        $this->postJson('/api/duo/'.$room['token'].'/signal', ['host_key' => $room['host_key'], 'signal' => ['type' => 'offer', 'description' => ['type' => 'offer', 'sdp' => 'v=0']]])
            ->assertOk()
            ->assertJsonStructure(['signal_id']);
    }

    public function test_duo_signal_requires_valid_role_and_host_key(): void
    {
        $room = $this->postJson('/api/duo/rooms')->assertCreated()->json();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'host', 'signal' => ['type' => 'offer', 'description' => ['type' => 'offer', 'sdp' => 'v=0']]])->assertForbidden();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'invalid', 'host_key' => $room['host_key'], 'signal' => []])->assertUnprocessable();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'host', 'host_key' => $room['host_key'], 'signal' => ['type' => 'unknown']])->assertUnprocessable();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'host', 'host_key' => $room['host_key'], 'signal' => ['type' => 'offer']])->assertUnprocessable();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'host', 'host_key' => $room['host_key'], 'signal' => ['type' => 'candidate']])->assertUnprocessable();
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'host', 'host_key' => $room['host_key'], 'signal' => ['type' => 'shoot-start', 'startAt' => 1_700_000_000_000, 'rounds' => 4]])
            ->assertOk()
            ->assertJsonStructure(['signal_id']);
        $this->postJson('/api/duo/'.$room['token'].'/signal', ['role' => 'guest', 'guest_key' => 'guest-key', 'signal' => ['type' => 'shoot-start', 'startAt' => 1_700_000_000_001, 'rounds' => 4]])
            ->assertForbidden();
        $this->getJson('/api/duo/'.$room['token'].'/state')->assertOk()->assertJsonPath('host_signals.0.type', 'shoot-start');
    }

    public function test_expired_duo_room_is_inaccessible(): void
    {
        $token = str_repeat('a', 48);
        DB::table('duo_rooms')->insert(['id' => (string) Str::uuid(), 'token' => $token, 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/duo/'.$token.'/state')->assertNotFound();
    }

    public function test_default_event_resolves_for_standalone_entry(): void
    {
        $this->getJson('/api/events/default')->assertOk()->assertJsonPath('event.event_code', 'demo');
    }

    public function test_invalid_event_code_returns_not_found(): void
    {
        $this->getJson('/api/events/resolve/not-real')->assertNotFound();
    }

    public function test_interest_selection_rejects_more_than_three_tags(): void
    {
        $event = $this->getJson('/api/events/demo')->json();
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true,
            'consent_public_display' => false,
            'consent_retention' => false,
        ])->json('session_id');
        $ids = collect($event['tags'])->pluck('id')->take(4)->all();

        $this->postJson("/api/sessions/{$session}/interests", ['tag_ids' => $ids])->assertUnprocessable();
    }

    public function test_print_is_disabled_even_when_session_has_no_photo(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);

        $this->withHeader('X-Session-Token', $session->json('session_token'))
            ->postJson('/api/sessions/'.$session->json('session_id').'/print')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Cetak dan antrean printer sementara dinonaktifkan.');
    }

    public function test_photo_upload_rejects_invalid_session_token(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false])->json('session_id');
        $file = UploadedFile::fake()->image('moment.jpg');
        $this->withHeader('X-Session-Token', 'invalid')->postJson("/api/sessions/{$session}/photo", ['photo' => $file])->assertForbidden();
    }

    public function test_photo_upload_is_rejected_without_persisting_media(): void
    {
        Storage::fake('local');
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);
        $id = $session->json('session_id');

        $this->withHeader('X-Session-Token', $session->json('session_token'))
            ->postJson('/api/sessions/'.$id.'/photo', ['photo' => UploadedFile::fake()->image('moment.jpg')])
            ->assertStatus(410)
            ->assertJsonPath('message', 'Upload foto dinonaktifkan. Foto diproses lokal di perangkat.');

        $this->assertNull(DB::table('guest_sessions')->where('id', $id)->value('photo_url'));
        $this->assertSame(0, DB::table('guest_sessions')->where('id', $id)->value('photo_attempts'));
        Storage::disk('local')->assertDirectoryEmpty('photos');
    }

    public function test_photo_url_is_disabled(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);

        $this->getJson('/api/sessions/'.$session->json('session_id').'/photo')
            ->assertStatus(410)
            ->assertJsonPath('message', 'Penyimpanan dan penyajian foto dinonaktifkan.');
    }

    public function test_print_queue_hides_other_organizer_events(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $this->postJson('/api/events', ['name' => 'Mine', 'event_code' => 'mine-event'])->assertCreated();
        $this->post('/logout');

        User::factory()->create(['email' => 'other@example.com', 'role' => 'organizer']);
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'password']);
        $this->getJson('/api/events/mine-event/print-queue')->assertForbidden();
    }

    public function test_guest_print_queue_is_disabled(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);

        $this->withHeader('X-Session-Token', $session->json('session_token'))
            ->postJson('/api/sessions/'.$session->json('session_id').'/print')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Cetak dan antrean printer sementara dinonaktifkan.');

        $this->assertSame(0, DB::table('print_jobs')->where('guest_id', $session->json('session_id'))->count());
    }

    public function test_report_requires_a_live_duo_room(): void
    {
        $this->postJson('/api/duo/not-a-room/report', ['reason' => 'spam'])->assertNotFound();
    }

    public function test_retention_consent_sets_expiry_from_retention_days(): void
    {
        $this->getJson('/api/events/demo');
        DB::table('events')->where('event_code', 'demo')->update(['retention_days' => 3, 'ends_at' => now()->addHour()]);
        $kept = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_retention' => true])->json('session_id');
        $dropped = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_retention' => false])->json('session_id');

        $this->assertTrue(now()->addDays(2)->lessThan(DB::table('guest_sessions')->where('id', $kept)->value('expires_at')));
        $this->assertTrue(now()->addDays(2)->greaterThan(DB::table('guest_sessions')->where('id', $dropped)->value('expires_at')));
    }

    public function test_expired_session_cannot_print_or_match(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);
        $id = $session->json('session_id');
        $token = $session->json('session_token');
        DB::table('guest_sessions')->where('id', $id)->update(['expires_at' => now()->subMinute()]);

        $tag = DB::table('interest_tags')->value('id');
        $this->withHeader('X-Session-Token', $token)->postJson('/api/sessions/'.$id.'/interests', ['tag_ids' => [$tag]])->assertStatus(410);
        $this->withHeader('X-Session-Token', $token)->postJson('/api/sessions/'.$id.'/print')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Cetak dan antrean printer sementara dinonaktifkan.');
    }

    public function test_disabled_live_match_returns_no_matches(): void
    {
        $this->getJson('/api/events/demo');
        DB::table('events')->where('event_code', 'demo')->update(['live_match_enabled' => false]);
        $open = fn (bool $public) => $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => $public, 'consent_retention' => false]);
        $a = $open(true);
        $b = $open(false);
        $tag = DB::table('interest_tags')->value('id');
        $this->withHeader('X-Session-Token', $a->json('session_token'))->postJson('/api/sessions/'.$a->json('session_id').'/interests', ['tag_ids' => [$tag]])->assertOk();
        $this->withHeader('X-Session-Token', $b->json('session_token'))->postJson('/api/sessions/'.$b->json('session_id').'/interests', ['tag_ids' => [$tag]])
            ->assertOk()->assertJsonPath('match', null)->assertJsonPath('matches', []);
    }

    public function test_session_accepts_event_code_with_different_case(): void
    {
        $this->getJson('/api/events/demo');
        $this->postJson('/api/events/DeMo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false])
            ->assertOk()
            ->assertJsonPath('event.event_code', 'demo');
    }

    public function test_session_binds_valid_booth_code(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $event = $this->postJson('/api/events', ['name' => 'Booth Event', 'event_code' => 'booth-event'])->json('event_code');
        $this->putJson('/api/events/'.$event, ['name' => 'Booth Event', 'status' => 'live', 'print_limit_per_guest' => 1, 'retention_days' => 7])->assertOk();
        $booth = $this->postJson('/api/events/'.$event.'/booths', ['name' => 'Gate'])->json('qr_code');

        $session = $this->postJson('/api/events/'.$event.'/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false, 'booth_code' => $booth])->assertOk()->json('session_id');

        $this->assertSame($booth, DB::table('booths')->where('id', DB::table('guest_sessions')->where('id', $session)->value('booth_id'))->value('qr_code'));
        $this->postJson('/api/events/'.$event.'/sessions', ['consent_age' => true, 'consent_privacy' => true, 'booth_code' => 'not-real'])->assertUnprocessable();
    }

    public function test_failing_a_queued_job_marks_it_failed_without_consuming_attempts(): void
    {
        $job = $this->openPrintJob();
        $this->actingAs(User::where('email', 'operator@example.com')->firstOrFail());

        $this->postJson('/api/print-jobs/'.$job.'/failed', ['error_message' => 'Printer offline'])->assertOk()->assertJsonPath('status', 'failed');
        $this->assertDatabaseHas('print_jobs', ['id' => $job, 'status' => 'failed', 'attempts' => 0]);
        $this->postJson('/api/print-jobs/'.$job.'/failed', ['error_message' => 'Retry'])->assertStatus(409);
    }

    public function test_admin_can_complete_a_job_claimed_by_an_operator(): void
    {
        $job = $this->openPrintJob();
        $this->actingAs(User::where('email', 'operator@example.com')->firstOrFail());
        $this->postJson('/api/print-jobs/'.$job.'/claim')->assertOk();
        $this->post('/logout');

        $admin = User::factory()->create(['email' => 'admin@example.com', 'role' => 'admin']);
        $this->actingAs($admin);
        $this->postJson('/api/print-jobs/'.$job.'/done')->assertOk();
        $this->assertDatabaseHas('print_jobs', ['id' => $job, 'status' => 'done']);
    }

    public function test_guest_print_status_does_not_expose_jobs_while_printing_is_disabled(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);

        $this->withHeader('X-Session-Token', $session->json('session_token'))
            ->getJson('/api/sessions/'.$session->json('session_id').'/print-status')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_reports_are_admin_only(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $this->getJson('/api/reports')->assertForbidden();
        $this->get('/reports')->assertForbidden();
        $this->post('/logout');

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password']);
        $this->getJson('/api/reports')->assertOk();
        $this->get('/reports')->assertOk();
    }

    public function test_anonymous_metrics_aggregate_daily_without_personal_data(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);
        $id = $session->json('session_id');
        $token = $session->json('session_token');
        $headers = ['X-Session-Token' => $token];
        $payload = ['metric_type' => 'strip_completed', 'mode' => 'single', 'event_code' => 'demo', 'session_id' => $id];
        $this->withHeaders($headers)->postJson('/api/metrics', [...$payload, 'strip_id' => 'strip-a'])->assertCreated();
        $this->withHeaders($headers)->postJson('/api/metrics', [...$payload, 'strip_id' => 'strip-b'])->assertCreated();
        $this->withHeaders($headers)->postJson('/api/metrics', ['metric_type' => 'strip_downloaded', 'mode' => 'single', 'event_code' => 'demo', 'session_id' => $id])->assertCreated();

        $this->assertDatabaseHas('session_metrics', ['metric_type' => 'strip_completed', 'metric_count' => 2, 'scope' => 'event']);
        $this->assertDatabaseHas('session_metrics', ['metric_type' => 'strip_downloaded', 'metric_count' => 1]);
        $this->assertArrayNotHasKey('guest_id', (array) DB::table('session_metrics')->first());
        $this->postJson('/api/metrics', ['metric_type' => 'match_formed', 'mode' => 'radar_match'])->assertUnprocessable();
        $this->withHeaders($headers)->postJson('/api/metrics', ['metric_type' => 'strip_completed', 'mode' => 'single', 'event_code' => 'not-real', 'session_id' => $id])->assertNotFound();
    }

    public function test_metrics_api_shows_anonymous_totals_only_to_owner(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $this->postJson('/api/events', ['name' => 'Metric Event', 'event_code' => 'metric-event'])->assertCreated();
        $this->putJson('/api/events/metric-event', ['name' => 'Metric Event', 'status' => 'live', 'print_limit_per_guest' => 1, 'retention_days' => 7])->assertOk();
        $session = $this->postJson('/api/events/metric-event/sessions', ['consent_age' => true, 'consent_privacy' => true, 'mode' => 'single']);
        $id = $session->json('session_id');
        $token = $session->json('session_token');
        $this->withHeader('X-Session-Token', $token)->postJson('/api/metrics', ['metric_type' => 'strip_completed', 'mode' => 'single', 'event_code' => 'metric-event', 'session_id' => $id])->assertCreated();
        $this->withHeader('X-Session-Token', $token)->postJson('/api/metrics', ['metric_type' => 'strip_downloaded', 'mode' => 'single', 'event_code' => 'metric-event', 'session_id' => $id])->assertCreated();
        $this->getJson('/api/events/metric-event/metrics')->assertOk()
            ->assertJsonPath('analytics.strip_completed', 1)
            ->assertJsonPath('analytics.strip_downloaded', 1)
            ->assertJsonPath('analytics.match_formed', 0);
        $this->post('/logout');

        User::factory()->create(['email' => 'other@example.com', 'role' => 'organizer']);
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'password']);
        $this->getJson('/api/events/metric-event/metrics')->assertForbidden();
    }

    public function test_match_metric_is_recorded_once_by_server_and_requires_session(): void
    {
        $this->getJson('/api/events/demo');
        $open = fn () => $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false]);
        $a = $open();
        $b = $open();
        $tag = DB::table('interest_tags')->value('id');
        $this->withHeader('X-Session-Token', $a->json('session_token'))->postJson('/api/sessions/'.$a->json('session_id').'/interests', ['tag_ids' => [$tag]])->assertOk();
        $this->withHeader('X-Session-Token', $b->json('session_token'))->postJson('/api/sessions/'.$b->json('session_id').'/interests', ['tag_ids' => [$tag]])->assertOk();
        $this->assertSame(1, (int) DB::table('match_logs')->count());
        $this->assertSame(1, (int) DB::table('session_metrics')->where('metric_type', 'match_formed')->sum('metric_count'));

        $payload = ['metric_type' => 'match_formed', 'mode' => 'radar_match', 'event_code' => 'demo', 'session_id' => $a->json('session_id')];
        $this->withHeader('X-Session-Token', $a->json('session_token'))->postJson('/api/metrics', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, (int) DB::table('session_metrics')->where('metric_type', 'match_formed')->sum('metric_count'));
        $this->postJson('/api/metrics', ['metric_type' => 'strip_downloaded', 'mode' => 'single', 'event_code' => 'demo'])->assertUnprocessable();
    }

    public function test_new_event_exposes_three_enabled_modes(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $this->postJson('/api/events', ['name' => 'Modes Event', 'event_code' => 'modes-event'])->assertCreated();
        $this->getJson('/api/events/modes-event')->assertOk()
            ->assertJsonPath('event.enable_single', true)
            ->assertJsonPath('event.enable_invite', true)
            ->assertJsonPath('event.enable_radar', true);
    }

    public function test_frame_upload_rejects_wrong_dimensions_and_bad_type(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $code = $this->postJson('/api/events', ['name' => 'Frame Event', 'event_code' => 'frame-event'])->json('event_code');

        $this->postJson("/api/events/{$code}/frame", ['frame' => UploadedFile::fake()->image('small.png', 320, 320)])
            ->assertUnprocessable()->assertJsonPath('message', 'Sisi terpanjang frame harus 600–4000 px.');
        $this->postJson("/api/events/{$code}/frame", ['frame' => UploadedFile::fake()->image('photo.jpg', 800, 800)])
            ->assertUnprocessable();
    }

    public function test_frame_upload_accepts_transparent_png_with_valid_size(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $code = $this->postJson('/api/events', ['name' => 'Alpha Event', 'event_code' => 'alpha-event'])->json('event_code');
        $image = imagecreatetruecolor(800, 800);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        $this->postJson("/api/events/{$code}/frame", ['frame' => UploadedFile::fake()->createWithContent('frame.png', $png)])
            ->assertCreated()->assertJsonPath('created', true);
    }

    public function test_event_bootstrap_exposes_scoped_frame_image_and_rejects_other_event_frame(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $alphaCode = $this->postJson('/api/events', ['name' => 'Alpha Frame Event', 'event_code' => 'alpha-frame'])->json('event_code');
        $betaCode = $this->postJson('/api/events', ['name' => 'Beta Frame Event', 'event_code' => 'beta-frame'])->json('event_code');
        $image = imagecreatetruecolor(800, 800);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        $this->postJson("/api/events/{$alphaCode}/frame", ['frame' => UploadedFile::fake()->createWithContent('frame.png', $png)])
            ->assertCreated();
        $bootstrap = $this->getJson("/api/events/{$alphaCode}")->assertOk();
        $frameId = $bootstrap->json('frames.0.id');
        $bootstrap->assertJsonPath('frames.0.image_url', url("/api/events/{$alphaCode}/frames/{$frameId}/image"));

        $this->get("/api/events/{$alphaCode}/frames/{$frameId}/image")->assertOk();
        $this->get("/api/events/{$betaCode}/frames/{$frameId}/image")->assertNotFound();
    }

    public function test_sponsor_logo_is_stored_and_served_for_owner_event(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $code = $this->postJson('/api/events', ['name' => 'Sponsor Event', 'event_code' => 'sponsor-event'])->json('event_code');

        $this->postJson("/api/events/{$code}/sponsor-logo", ['logo' => UploadedFile::fake()->image('logo.png', 200, 100)])
            ->assertCreated()->assertJsonPath('url', fn ($url) => str_ends_with($url, "/api/events/{$code}/sponsor-logo"));
        $this->assertNotNull(DB::table('events')->where('event_code', $code)->value('sponsor_logo_path'));
        $this->get("/api/events/{$code}/sponsor-logo")->assertOk();
    }

    public function test_qr_endpoint_returns_local_event_url_without_third_party_image(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $code = $this->postJson('/api/events', ['name' => 'QR Event', 'event_code' => 'qr-event'])->json('event_code');

        $this->getJson("/api/events/{$code}/qr")->assertOk()
            ->assertJsonPath('url', url('/event/qr-event'))
            ->assertJsonMissingPath('qr_url');
    }

    public function test_disabled_event_mode_rejects_new_session(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $code = $this->postJson('/api/events', ['name' => 'Mode Event', 'event_code' => 'mode-event'])->json('event_code');
        $this->putJson("/api/events/{$code}", ['name' => 'Mode Event', 'status' => 'live', 'print_limit_per_guest' => 1, 'retention_days' => 7, 'enable_radar' => false])->assertOk();

        $this->postJson("/api/events/{$code}/sessions", ['mode' => 'radar_match', 'consent_age' => true, 'consent_privacy' => true])->assertForbidden();
        $this->postJson("/api/events/{$code}/sessions", ['mode' => 'single', 'consent_age' => true, 'consent_privacy' => true])->assertOk();
    }

    public function test_strip_completed_metric_is_deduplicated_per_session(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);
        $id = $session->json('session_id');
        $token = $session->json('session_token');
        $payload = ['metric_type' => 'strip_completed', 'mode' => 'single', 'event_code' => 'demo', 'session_id' => $id];

        $this->withHeader('X-Session-Token', $token)->postJson('/api/metrics', $payload)->assertCreated()->assertJsonMissing(['duplicate' => true]);
        $this->withHeader('X-Session-Token', $token)->postJson('/api/metrics', $payload)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, (int) DB::table('session_metrics')->where('metric_type', 'strip_completed')->sum('metric_count'));
    }

    public function test_radar_candidates_returns_active_consenting_guests(): void
    {
        $this->getJson('/api/events/demo');
        $a = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Alice']);
        $b = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Bob']);
        $c = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false, 'display_name' => 'Charlie']);

        $res = $this->withHeaders([
            'X-Session-Token' => $a->json('session_token'),
            'X-Session-Id' => $a->json('session_id'),
        ])->getJson('/api/radar/candidates')->assertOk();

        $candidates = collect($res->json('candidates'));
        $this->assertTrue($candidates->contains('id', $b->json('session_id')));
        $this->assertFalse($candidates->contains('id', $a->json('session_id')));
        $this->assertFalse($candidates->contains('id', $c->json('session_id')));
    }

    public function test_radar_match_request_and_accept_flow_creates_duo_room_and_records_metric(): void
    {
        $this->getJson('/api/events/demo');
        $alice = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Alice']);
        $bob = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Bob']);

        $aliceHeaders = [
            'X-Session-Token' => $alice->json('session_token'),
            'X-Session-Id' => $alice->json('session_id'),
        ];
        $bobHeaders = [
            'X-Session-Token' => $bob->json('session_token'),
            'X-Session-Id' => $bob->json('session_id'),
        ];

        // Alice sends match request to Bob
        $reqRes = $this->withHeaders($aliceHeaders)->postJson('/api/radar/request', [
            'target_id' => $bob->json('session_id'),
        ])->assertCreated();

        $requestId = $reqRes->json('request_id');

        // Bob checks inbox and sees incoming request
        $inbox = $this->withHeaders($bobHeaders)->getJson('/api/radar/inbox')->assertOk();
        $this->assertSame($requestId, $inbox->json('incoming.request_id'));
        $this->assertSame('Alice', $inbox->json('incoming.display_name'));

        // Bob accepts request
        $acceptRes = $this->withHeaders($bobHeaders)->postJson('/api/radar/respond', [
            'request_id' => $requestId,
            'action' => 'accept',
        ])->assertOk();

        $roomToken = $acceptRes->json('room_token');
        $this->assertNotEmpty($roomToken);
        $this->assertDatabaseHas('duo_rooms', ['token' => $roomToken, 'host_name' => 'Bob', 'guest_name' => 'Alice']);

        // Alice checks inbox and sees accepted with room token
        $aliceInbox = $this->withHeaders($aliceHeaders)->getJson('/api/radar/inbox')->assertOk();
        $this->assertSame('accepted', $aliceInbox->json('outgoing.status'));
        $this->assertSame($roomToken, $aliceInbox->json('outgoing.room_token'));

        // Metric match_formed recorded
        $this->assertDatabaseHas('session_metrics', ['metric_type' => 'match_formed']);
    }

    public function test_radar_match_request_declined_enforces_cooldown(): void
    {
        $this->getJson('/api/events/demo');
        $alice = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Alice']);
        $bob = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => true, 'consent_retention' => false, 'display_name' => 'Bob']);

        $aliceHeaders = [
            'X-Session-Token' => $alice->json('session_token'),
            'X-Session-Id' => $alice->json('session_id'),
        ];
        $bobHeaders = [
            'X-Session-Token' => $bob->json('session_token'),
            'X-Session-Id' => $bob->json('session_id'),
        ];

        $reqRes = $this->withHeaders($aliceHeaders)->postJson('/api/radar/request', [
            'target_id' => $bob->json('session_id'),
        ])->assertCreated();

        $requestId = $reqRes->json('request_id');

        // Bob declines
        $this->withHeaders($bobHeaders)->postJson('/api/radar/respond', [
            'request_id' => $requestId,
            'action' => 'decline',
        ])->assertOk();

        // Alice tries to request Bob again immediately -> 429 cooldown
        $this->withHeaders($aliceHeaders)->postJson('/api/radar/request', [
            'target_id' => $bob->json('session_id'),
        ])->assertStatus(429);
    }

    private function openPrintJob(): string
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_age' => true, 'consent_privacy' => true, 'consent_public_display' => false, 'consent_retention' => false]);
        $id = (string) Str::uuid();

        DB::table('print_jobs')->insert([
            'id' => $id,
            'event_id' => DB::table('events')->where('event_code', 'demo')->value('id'),
            'guest_id' => $session->json('session_id'),
            'idempotency_key' => 'job-key-'.Str::random(10),
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
