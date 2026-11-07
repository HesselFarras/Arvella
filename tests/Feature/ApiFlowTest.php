<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_join_event_choose_interests_and_view_metrics(): void
    {
        $event = $this->getJson('/api/events/demo')->assertOk()->json();
        $this->assertSame('Founders Gathering', $event['event']['name']);

        $session = $this->postJson('/api/events/demo/sessions', [
            'consent_public_display' => false,
            'consent_retention' => false,
        ])->assertOk()->json('session_id');

        $tag = $event['tags'][0]['id'];
        $this->postJson("/api/sessions/{$session}/interests", ['tag_ids' => [$tag]])->assertOk()->assertJsonPath('match', null);
        $metrics = $this->getJson('/api/events/demo/metrics')->assertOk()->json();

        $this->assertSame(1, $metrics['guests']);
        $this->assertSame(0, $metrics['photos']);
        $this->deleteJson("/api/sessions/{$session}")->assertOk()->assertJson(['deleted' => true]);
        $this->assertDatabaseMissing('guest_sessions', ['id' => $session]);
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
        $session = $this->postJson('/api/events/demo/sessions')->json('session_id');
        $ids = collect($event['tags'])->pluck('id')->take(4)->all();

        $this->postJson("/api/sessions/{$session}/interests", ['tag_ids' => $ids])->assertUnprocessable();
    }
}
