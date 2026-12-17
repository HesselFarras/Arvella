<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RadarMutualConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_match_request_can_only_be_accepted_once(): void
    {
        $this->getJson('/api/events/demo')->assertOk();
        $createSession = fn (string $name) => $this->postJson('/api/events/demo/sessions', [
            'consent_age' => true,
            'consent_privacy' => true,
            'consent_public_display' => true,
            'consent_retention' => false,
            'display_name' => $name,
        ])->assertOk();
        $alice = $createSession('Alice');
        $bob = $createSession('Bob');
        $aliceHeaders = ['X-Session-Token' => $alice->json('session_token'), 'X-Session-Id' => $alice->json('session_id')];
        $bobHeaders = ['X-Session-Token' => $bob->json('session_token'), 'X-Session-Id' => $bob->json('session_id')];
        $request = $this->withHeaders($aliceHeaders)->postJson('/api/radar/request', ['target_id' => $bob->json('session_id')])->assertCreated();
        $payload = ['request_id' => $request->json('request_id'), 'action' => 'accept'];

        $accepted = $this->withHeaders($bobHeaders)->postJson('/api/radar/respond', $payload)->assertOk();
        $this->withHeaders($bobHeaders)->postJson('/api/radar/respond', $payload)->assertStatus(410);

        $this->assertDatabaseHas('match_requests', [
            'id' => $request->json('request_id'),
            'scope' => 'event',
            'event_id' => DB::table('guest_sessions')->where('id', $bob->json('session_id'))->value('event_id'),
            'status' => 'accepted',
            'room_token' => $accepted->json('room_token'),
        ]);
        $this->assertSame(1, DB::table('duo_rooms')->where('token', $accepted->json('room_token'))->count());
    }
}
