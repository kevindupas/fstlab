<?php

namespace Tests\Feature;

use App\Models\Experiment;
use App\Models\ExperimentLink;
use App\Models\ExperimentSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParticipantSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private ExperimentLink $link;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['supervisor', 'principal_experimenter', 'secondary_experimenter'] as $role) {
            Role::create(['name' => $role]);
        }

        $creator = User::factory()->create();
        $experiment = Experiment::create([
            'name' => 'Test',
            'description' => 'Test',
            'type' => 'image',
            'created_by' => $creator->id,
        ]);
        $this->link = ExperimentLink::create([
            'experiment_id' => $experiment->id,
            'user_id' => $creator->id,
            'link' => 'abc123',
            'status' => 'start',
        ]);
    }

    private function register(): array
    {
        $response = $this->postJson('/api/experiment/register/abc123', [
            'participant_number' => 'P-1',
            'browser' => 'Firefox',
            'device_type' => 'desktop',
            'operating_system' => 'macOS',
            'screen_width' => 1920,
            'screen_height' => 1080,
        ])->assertOk();

        return $response->json('session');
    }

    private function payload(): array
    {
        return ['group_data' => [['id' => 1]], 'duration' => 42];
    }

    public function test_register_returns_a_token_but_never_its_hash(): void
    {
        $session = $this->register();

        $this->assertNotEmpty($session['token']);
        $this->assertArrayNotHasKey('token_hash', $session);
    }

    public function test_save_without_or_with_wrong_token_is_rejected(): void
    {
        $session = $this->register();

        $this->postJson("/api/experiment/save/{$session['id']}", $this->payload())->assertNotFound();
        $this->postJson("/api/experiment/save/{$session['id']}", $this->payload(), ['X-Session-Token' => 'nope'])
            ->assertNotFound();

        $this->assertSame('created', ExperimentSession::find($session['id'])->status);
    }

    public function test_save_with_token_works_once_then_session_is_locked(): void
    {
        $session = $this->register();
        $headers = ['X-Session-Token' => $session['token']];

        $this->postJson("/api/experiment/save/{$session['id']}", $this->payload(), $headers)->assertOk();
        $this->assertSame('completed', ExperimentSession::find($session['id'])->status);

        // Une session terminée ne peut plus être réécrite ni supprimée.
        $this->postJson("/api/experiment/save/{$session['id']}", $this->payload(), $headers)->assertStatus(409);
        $this->deleteJson("/api/experiment/session/{$session['id']}", [], $headers)->assertStatus(409);
    }

    public function test_delete_requires_the_token(): void
    {
        $session = $this->register();

        $this->deleteJson("/api/experiment/session/{$session['id']}")->assertNotFound();
        $this->assertNotNull(ExperimentSession::find($session['id']));

        $this->deleteJson("/api/experiment/session/{$session['id']}", [], ['X-Session-Token' => $session['token']])
            ->assertOk();
        $this->assertNull(ExperimentSession::find($session['id']));
    }

    public function test_errors_log_only_accepts_known_types(): void
    {
        $session = $this->register();

        $this->postJson("/api/experiment/save/{$session['id']}", $this->payload() + [
            'errors_log' => [['type' => '<img src=x onerror=alert(1)>', 'time' => 0]],
        ], ['X-Session-Token' => $session['token']])->assertUnprocessable();
    }
}
