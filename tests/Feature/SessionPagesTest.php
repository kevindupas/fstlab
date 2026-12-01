<?php

namespace Tests\Feature;

use App\Filament\Pages\Experiments\Sessions\ExperimentSessionDetails;
use App\Filament\Pages\Experiments\Sessions\ExperimentSessionExport;
use App\Filament\Pages\Experiments\Sessions\ExperimentSessionsExportAll;
use App\Models\Experiment;
use App\Models\ExperimentLink;
use App\Models\ExperimentSession;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SessionPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $stranger;
    private ExperimentSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->owner = User::factory()->create(['status' => 'approved']);
        $this->owner->syncRoles(['principal_experimenter']);
        $this->stranger = User::factory()->create(['status' => 'approved']);
        $this->stranger->syncRoles(['principal_experimenter']);

        $experiment = Experiment::create([
            'name' => 'Exp', 'description' => 'd', 'type' => 'image', 'created_by' => $this->owner->id,
        ]);
        $link = ExperimentLink::create([
            'experiment_id' => $experiment->id, 'user_id' => $this->owner->id, 'link' => 'l1', 'status' => 'start',
        ]);
        $this->session = ExperimentSession::create([
            'experiment_id' => $experiment->id,
            'experiment_link_id' => $link->id,
            'participant_number' => 'P-1',
            'status' => 'completed',
            'group_data' => [['name' => 'G1', 'comment' => 'c', 'color' => '#f00', 'elements' => [
                ['id' => 1, 'url' => 'experiments/images/2025-01-01-120000-a.png', 'x' => 1, 'y' => 2],
            ]]],
            'actions_log' => [['type' => 'move', 'id' => 1, 'x' => 1, 'y' => 2, 'time' => 0]],
            'errors_log' => [['type' => 'audio', 'time' => 1700000000000]],
            'canvas_size' => ['width_cm' => 30, 'height_cm' => 20, 'width_px' => 1000, 'height_px' => 700, 'dpi' => 96],
            'browser' => 'x', 'device_type' => 'x', 'operating_system' => 'x', 'screen_width' => 1, 'screen_height' => 1,
            'duration' => 10,
        ]);
    }

    public function test_owner_sees_session_details(): void
    {
        $this->actingAs($this->owner)
            ->get("/admin/experiment-session-details/{$this->session->id}")
            ->assertOk()
            ->assertSee('P-1');
    }

    public function test_stranger_cannot_see_session_details(): void
    {
        $this->actingAs($this->stranger)
            ->get("/admin/experiment-session-details/{$this->session->id}")
            ->assertForbidden();
    }

    public function test_single_session_export_downloads(): void
    {
        $this->actingAs($this->owner);

        foreach (['matrix', 'individual', 'both'] as $format) {
            Livewire::test(ExperimentSessionExport::class, ['record' => $this->session])
                ->set('export_format', $format)
                ->call('export')
                ->assertHasNoErrors()
                ->assertFileDownloaded();
        }
    }

    public function test_export_all_downloads_for_owner_only(): void
    {
        $this->actingAs($this->owner);
        $this->get('/admin/experiment-sessions-export-all?record=' . $this->session->experiment_id)->assertOk();
        $this->actingAs($this->stranger)
            ->get('/admin/experiment-sessions-export-all?record=' . $this->session->experiment_id)
            ->assertForbidden();
    }
}
