<?php

namespace App\Filament\Pages\Experiments\Sessions;

use App\Services\SessionExporter;
use App\Models\Experiment;
use App\Models\ExperimentSession;
use App\Traits\HasExperimentAccess;
use Filament\Forms\Components\Radio;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class ExperimentSessionsExportAll extends Page
{
    use HasExperimentAccess;
    protected static bool $shouldRegisterNavigation = false;
    protected static string $view = 'filament.pages.experiments.sessions.experiment-sessions-export-all';


    #[Locked]
    public ?int $experiment_id = null;
    public string $export_format = 'matrix';
    public string $csv_delimiter = 'tab';

    public function mount(): void
    {
        $this->experiment_id = request()->query('record');

        if (!$this->experiment_id) {
            redirect()->route('filament.admin.resources.experiment-sessions.index')
                ->with('error', 'Expérience non trouvée');
            return;
        }

        $experiment = Experiment::findOrFail($this->experiment_id);
        abort_unless($this->canViewExperimentSessions($experiment), 403);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Radio::make('export_format')
                    ->label(false)
                    ->options([
                        'matrix' => 'Format Matrice',
                        'individual' => 'Format Fichiers Individuels',
                        'both' => 'Les Deux Formats',
                    ])
                    ->default('matrix')
                    ->inline()
                    ->live(),

                Radio::make('csv_delimiter')
                    ->label(false)
                    ->options([
                        'tab' => 'Tabulation',
                        'comma' => 'Virgule (,)',
                        'semicolon' => 'Point-virgule (;)',
                    ])
                    ->default('tab')
                    ->inline()
                    ->live()
            ]);
    }

    public function export()
    {
        $sessions = ExperimentSession::query()
            ->where('experiment_id', $this->experiment_id)
            ->where('status', 'completed')
            ->get();

        $exporter = new SessionExporter($sessions, SessionExporter::delimiter($this->csv_delimiter));

        return $exporter->export($this->export_format);
    }

    public function getTitle(): string
    {
        return "Export des données";
    }
}
