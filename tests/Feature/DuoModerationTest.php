<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DuoModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_radar_match_room_can_block_verified_pair_and_excludes_them_from_event_radar(): void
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
        $room = $this->withHeaders($bobHeaders)->postJson('/api/radar/respond', ['request_id' => $request->json('request_id'), 'action' => 'accept'])->assertOk();
        $token = $room->json('room_token');
        $hostKey = $room->json('host_key');

        $this->postJson("/api/duo/{$token}/block", ['role' => 'guest', 'guest_key' => 'guest-key'])
            ->assertForbidden();
        $this->postJson("/api/duo/{$token}/block", ['role' => 'host', 'host_key' => $hostKey])->assertOk()->assertJson(['blocked' => true, 'room_closed' => true]);

        $this->assertDatabaseHas('event_guest_blocks', [
            'event_id' => DB::table('guest_sessions')->where('id', $bob->json('session_id'))->value('event_id'),
            'guest_a' => min($alice->json('session_id'), $bob->json('session_id')),
            'guest_b' => max($alice->json('session_id'), $bob->json('session_id')),
            'blocked_by' => $bob->json('session_id'),
        ]);
        $this->assertDatabaseMissing('duo_rooms', ['token' => $token]);
        $this->withHeaders($aliceHeaders)->getJson('/api/radar/candidates')->assertOk()->assertJsonMissing(['id' => $bob->json('session_id')]);
        $this->withHeaders($aliceHeaders)->postJson('/api/radar/request', ['target_id' => $bob->json('session_id')])->assertStatus(409);
    }

    public function test_room_rejects_unverified_block_and_wrong_leave_key(): void
    {
        $room = $this->postJson('/api/duo/rooms', ['name' => 'Host'])->assertCreated();
        $token = $room->json('token');

        $this->postJson("/api/duo/{$token}/block", ['role' => 'host', 'host_key' => $room->json('host_key')])->assertStatus(409);
        $this->deleteJson("/api/duo/{$token}", ['role' => 'host', 'host_key' => 'incorrect'])->assertForbidden();
        $this->assertDatabaseHas('duo_rooms', ['token' => $token]);
    }

    public function test_host_and_guest_can_leave_room_only_with_their_own_keys(): void
    {
        $host = $this->postJson('/api/duo/rooms', ['name' => 'Host'])->assertCreated();
        $token = $host->json('token');
        $guestKey = 'guest-key-for-this-room';

        $this->postJson("/api/duo/{$token}/signal", [
            'role' => 'guest',
            'guest_key' => $guestKey,
            'signal' => ['type' => 'candidate', 'candidate' => ['candidate' => 'candidate:test']],
        ])->assertOk();
        $this->deleteJson("/api/duo/{$token}", ['role' => 'guest', 'guest_key' => $guestKey])->assertOk()->assertJson(['left' => true]);
        $this->assertDatabaseMissing('duo_rooms', ['token' => $token]);

        $host2 = $this->postJson('/api/duo/rooms', ['name' => 'Host'])->assertCreated();
        $this->deleteJson('/api/duo/'.$host2->json('token'), ['role' => 'host', 'host_key' => $host2->json('host_key')])->assertOk();
        $this->assertDatabaseMissing('duo_rooms', ['token' => $host2->json('token')]);
    }
}
