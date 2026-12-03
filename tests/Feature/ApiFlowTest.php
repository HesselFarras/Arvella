<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_join_event_choose_interests_and_view_metrics(): void
    {
        $event = $this->getJson('/api/events/demo')->assertOk()->json();
        $this->assertSame('Founders Gathering', $event['event']['name']);

        $sessionResponse = $this->postJson('/api/events/demo/sessions', [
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

    public function test_dashboard_rejects_unauthorized_owner(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'organizer@example.com', 'password' => 'password']);
        $event = $this->postJson('/api/events', ['name' => 'Owned Event', 'event_code' => 'owned-event'])->json('event_code');
        $this->post('/logout');
        \App\Models\User::factory()->create(['email' => 'other@example.com']);
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'password']);
        $this->get('/dashboard/' . $event)->assertForbidden();
    }

    public function test_duo_room_can_be_created_read_and_deleted(): void
    {
        $room = $this->postJson('/api/duo/rooms', ['name' => 'A'])->assertCreated()->json();
        $token = $room['token'];
        $this->postJson('/api/duo/' . $token . '/signal', ['role' => 'host', 'name' => 'A', 'signal' => ['type' => 'offer']])->assertOk();
        $this->getJson('/api/duo/' . $token . '/state')->assertOk()->assertJsonPath('host_signal.type', 'offer');
        $this->deleteJson('/api/duo/' . $token)->assertOk()->assertJson(['left' => true]);
        $this->getJson('/api/duo/' . $token . '/state')->assertNotFound();
    }

    public function test_expired_duo_room_is_inaccessible(): void
    {
        $token = str_repeat('a', 48);
        DB::table('duo_rooms')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'token' => $token, 'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/duo/' . $token . '/state')->assertNotFound();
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
        $session = $this->postJson('/api/events/demo/sessions', [
            'consent_public_display' => false,
            'consent_retention' => false,
        ])->json('session_id');
        $ids = collect($event['tags'])->pluck('id')->take(4)->all();

        $this->postJson("/api/sessions/{$session}/interests", ['tag_ids' => $ids])->assertUnprocessable();
    }

    public function test_print_requires_a_photo(): void
    {
        $this->getJson('/api/events/demo');
        $sessionResponse = $this->postJson('/api/events/demo/sessions', [
            'consent_public_display' => false,
            'consent_retention' => false,
        ]);
        $session = $sessionResponse->json('session_id');
        $token = $sessionResponse->json('session_token');

        $this->withHeader('X-Session-Token', $token)->postJson("/api/sessions/{$session}/print")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Ambil foto terlebih dahulu.');
    }

    public function test_photo_upload_rejects_invalid_session_token(): void
    {
        $this->getJson('/api/events/demo');
        $session = $this->postJson('/api/events/demo/sessions', ['consent_public_display' => false, 'consent_retention' => false])->json('session_id');
        $file = \Illuminate\Http\UploadedFile::fake()->image('moment.jpg');
        $this->withHeader('X-Session-Token', 'invalid')->postJson("/api/sessions/{$session}/photo", ['photo' => $file])->assertForbidden();
    }

    public function test_photo_upload_is_limited_to_five_attempts(): void
    {
        $this->getJson('/api/events/demo');
        $sessionResponse = $this->postJson('/api/events/demo/sessions', [
            'consent_public_display' => false,
            'consent_retention' => false,
        ]);
        $session = $sessionResponse->json('session_id');
        $token = $sessionResponse->json('session_token');
        $file = \Illuminate\Http\UploadedFile::fake()->image('moment.jpg', 100, 100);

        foreach (range(1, 5) as $attempt) {
            $this->withHeader('X-Session-Token', $token)->postJson("/api/sessions/{$session}/photo", ['photo' => $file])->assertOk();
        }

        $this->postJson("/api/sessions/{$session}/photo", ['photo' => $file])
            ->assertTooManyRequests();
    }
}
