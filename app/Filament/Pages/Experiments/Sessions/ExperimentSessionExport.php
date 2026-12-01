<?php

namespace App\Filament\Pages\Experiments\Sessions;

use App\Services\SessionExporter;
use App\Models\ExperimentSession;
use App\Traits\HasExperimentAccess;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class ExperimentSessionExport extends Page
{
    use HasExperimentAccess;

    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $slug = 'experiment-session-export/{record}';
    protected static ?string $model = ExperimentSession::class;
    protected static string $view = 'filament.pages.experiments.sessions.experiment-session-export';

    public ExperimentSession $record;
    #[Locked]
    public ?int $experiment_id = null;
    public string $export_format = 'matrix';
    public string $csv_delimiter = 'tab';

    public function mount(): void
    {
        if (!$this->record) {
            redirect()->route('filament.admin.resources.experiment-sessions.index')
                ->with('error', __('pages.experiment_session_export.error.not_found'));
            return;
        }

        abort_unless(
            $this->record->experiment && $this->canViewExperimentSessions($this->record->experiment),
            403
        );

        $this->experiment_id = $this->record->experiment_id;
    }

    public function export()
    {
        $exporter = new SessionExporter(
            collect([$this->record]),
            SessionExporter::delimiter($this->csv_delimiter),
            label: $this->record->participant_number,
            participantsFolder: false,
        );

        return $exporter->export($this->export_format);
    }

    public function getTitle(): string
    {
        return __('pages.experiment_session_export.title', [
            'participant' => $this->record->participant_number
        ]);
    }
}
