<?php

namespace App\Filament\Pages\Experiments\Sessions;

use App\Services\SessionExporter;
use App\Models\ExperimentSession;
use App\Traits\HasExperimentAccess;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class BulkExperimentSessionExport extends Page
{
    use HasExperimentAccess;

    protected static bool $shouldRegisterNavigation = false;
    protected static string $view = 'filament.pages.experiments.sessions.bulk-experiment-session-export';

    #[Locked]
    public array $recordIds = [];
    #[Locked]
    public ?int $experiment_id = null;
    public string $export_format = 'matrix';
    public string $csv_delimiter = 'tab';

    public function mount(): void
    {
        $this->recordIds = session('selected_sessions', []);
        if (empty($this->recordIds)) {
            redirect()->route('filament.admin.resources.experiment-sessions.index')
                ->with('error', __('pages.bulk_experiment_session_export.error.no_selection'));
            return;
        }

        $this->experiment_id = ExperimentSession::find($this->recordIds[0])->experiment_id;
    }

    public function export()
    {
        $sessions = ExperimentSession::query()
            ->with('experiment')
            ->whereIn('id', $this->recordIds)
            ->where('status', 'completed')
            ->get();

        abort_unless($this->canViewAll($sessions), 403);

        $exporter = new SessionExporter(
            $sessions,
            SessionExporter::delimiter($this->csv_delimiter),
            withBom: true,
        );

        return $exporter->export($this->export_format);
    }

    // Toutes les sessions sélectionnées doivent appartenir à des expériences consultables.
    private function canViewAll($sessions): bool
    {
        return $sessions->pluck('experiment')->filter()->unique('id')
            ->every(fn($experiment) => $this->canViewExperimentSessions($experiment));
    }

    public function getTitle(): string
    {
        $count = count($this->recordIds);
        return __('pages.bulk_experiment_session_export.title', [
            'count' => $count,
            'plural' => $count > 1 ? 's' : ''
        ]);
    }
}
