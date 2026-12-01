<?php

namespace Tests\Feature;

use App\Models\Experiment;
use App\Models\ExperimentLink;
use App\Models\ExperimentSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SessionJsonEncodingTest extends TestCase
{
    use RefreshDatabase;

    private ExperimentLink $link;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'principal_experimenter']);
        $creator = User::factory()->create();
        $experiment = Experiment::create([
            'name' => 'Test', 'description' => 'Test', 'type' => 'image', 'created_by' => $creator->id,
        ]);
        $this->link = ExperimentLink::create([
            'experiment_id' => $experiment->id, 'user_id' => $creator->id, 'link' => 'abc123', 'status' => 'start',
        ]);
    }

    private function legacySession(): int
    {
        // Format historique : chaîne JSON encodée dans du JSON.
        return DB::table('experiment_sessions')->insertGetId([
            'experiment_id' => $this->link->experiment_id,
            'experiment_link_id' => $this->link->id,
            'participant_number' => 'P-OLD',
            'status' => 'completed',
            'group_data' => json_encode(json_encode([['name' => 'Été', 'comment' => null]])),
            'actions_log' => json_encode(json_encode([['type' => 'move', 'id' => 1]])),
            'errors_log' => json_encode(json_encode(null)),
            'canvas_size' => json_encode(json_encode(['dpi' => 96])),
            'browser' => 'x', 'device_type' => 'x', 'operating_system' => 'x',
            'screen_width' => 1, 'screen_height' => 1,
        ]);
    }

    public function test_save_stores_plain_json(): void
    {
        $session = $this->postJson('/api/experiment/register/abc123', [
            'participant_number' => 'P-1', 'browser' => 'x', 'device_type' => 'x',
            'operating_system' => 'x', 'screen_width' => 1, 'screen_height' => 1,
        ])->json('session');

        $this->postJson("/api/experiment/save/{$session['id']}", [
            'group_data' => [['name' => 'Été']],
            'duration' => 10,
        ], ['X-Session-Token' => $session['token']])->assertOk();

        $raw = DB::table('experiment_sessions')->where('id', $session['id'])->first();
        $this->assertIsArray(json_decode($raw->group_data, true));
        $this->assertNull($raw->errors_log);
    }

    public function test_decode_json_returns_same_shape_for_old_and_new_rows(): void
    {
        $old = ExperimentSession::find($this->legacySession());
        $expected = [['name' => 'Été', 'comment' => null]];

        $this->assertSame($expected, ExperimentSession::decodeJson($old->group_data, true));
        $this->assertSame('Été', ExperimentSession::decodeJson($old->group_data)[0]->name);
        $this->assertNull(ExperimentSession::decodeJson($old->errors_log));

        $migration = include database_path('migrations/2026_12_01_000001_unwrap_double_encoded_session_json.php');
        $migration->up();
        $migration->up(); // idempotent

        $new = ExperimentSession::find($old->id);
        $this->assertSame($expected, ExperimentSession::decodeJson($new->group_data, true));
        $this->assertSame('Été', ExperimentSession::decodeJson($new->group_data)[0]->name);
        $this->assertSame(['dpi' => 96], ExperimentSession::decodeJson($new->canvas_size, true));

        $raw = DB::table('experiment_sessions')->where('id', $old->id)->first();
        $this->assertNull($raw->errors_log);
        $this->assertIsArray(json_decode($raw->actions_log, true));
    }
}
