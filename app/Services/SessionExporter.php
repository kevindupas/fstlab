<?php

namespace App\Services;

use App\Models\ExperimentSession;
use Illuminate\Support\Collection;
use League\Csv\Writer;
use RuntimeException;
use ZipArchive;

/**
 * Export des résultats de sessions (tri libre) pour l'analyse :
 * - "matrix" : une matrice média × participant (numéro du groupe du média)
 * - "individual" : un fichier par participant + un fichier avec commentaires
 * - "both" : les deux dans un même ZIP
 * Le script R d'analyse est joint quand il existe.
 */
class SessionExporter
{
    private const R_SCRIPT_NAME = 'FST-Script Shiny FST-LAB.R';

    public const DELIMITERS = [
        'tab' => "\t",
        'comma' => ',',
        'semicolon' => ';',
    ];

    /**
     * @param Collection<int, ExperimentSession> $sessions
     * @param string|null $label  ajouté aux noms de fichiers (ex. numéro de participant)
     * @param bool $withBom  BOM UTF-8 en tête de la matrice (lecture des accents dans Excel)
     * @param bool $participantsFolder  dans l'export "both", ranger les fichiers individuels dans participants/
     */
    public function __construct(
        private Collection $sessions,
        private string $delimiter = "\t",
        private ?string $label = null,
        private bool $withBom = false,
        private bool $participantsFolder = true,
    ) {}

    public static function delimiter(string $key): string
    {
        return self::DELIMITERS[$key] ?? "\t";
    }

    public function export(string $format)
    {
        return match ($format) {
            'individual' => $this->individual(),
            'both' => $this->both(),
            default => $this->matrix(),
        };
    }

    public function matrix()
    {
        $rScriptPath = $this->rScriptPath();

        // Sans script R : la matrice seule, en CSV.
        if (!file_exists($rScriptPath)) {
            $content = $this->matrixContent();

            return response()->streamDownload(function () use ($content) {
                echo $content;
            }, $this->fileName('matrice', 'csv'));
        }

        return $this->zip($this->fileName('export_matrice', 'zip'), function (ZipArchive $zip) {
            $zip->addFromString('matrice.csv', $this->matrixContent());
        });
    }

    public function individual()
    {
        $name = 'export_' . ($this->label ?? 'participants') . '_' . date('Y-m-d') . '.zip';

        return $this->zip($name, function (ZipArchive $zip) {
            $this->addParticipantFiles($zip, '');
        });
    }

    public function both()
    {
        return $this->zip($this->fileName('export_complet', 'zip'), function (ZipArchive $zip) {
            $zip->addFromString('matrice.csv', $this->matrixContent());
            $this->addParticipantFiles($zip, $this->participantsFolder ? 'participants/' : '');
        });
    }

    public function matrixContent(): string
    {
        $csv = Writer::fromString();
        $csv->setDelimiter($this->delimiter);

        $csv->insertOne(array_merge([''], $this->sessions->pluck('participant_number')->all()));

        // Média -> numéro de groupe, pour chaque session
        $mediaGroups = [];
        foreach ($this->sessions as $session) {
            foreach ($this->groups($session) as $groupIndex => $group) {
                foreach ($group['elements'] ?? [] as $element) {
                    $mediaGroups[self::cleanMediaName($element['url'])][$session->id] = $groupIndex + 1;
                }
            }
        }

        $mediaNames = array_keys($mediaGroups);
        sort($mediaNames);

        foreach ($mediaNames as $mediaName) {
            $row = [$mediaName];
            foreach ($this->sessions as $session) {
                $row[] = $mediaGroups[$mediaName][$session->id] ?? '';
            }
            $csv->insertOne($row);
        }

        return ($this->withBom ? "\xEF\xBB\xBF" : '') . $csv->toString();
    }

    public function participantContent(ExperimentSession $session, bool $withComments): string
    {
        $content = $session->participant_number . "\n";

        foreach ($this->groups($session) as $group) {
            $mediaNames = array_map(
                fn($element) => self::cleanMediaName($element['url']),
                $group['elements'] ?? []
            );
            $content .= implode($this->delimiter, $mediaNames) . "\n";

            if ($withComments) {
                $content .= ($group['comment'] ?? '') . "\n";
            }
        }

        return $content;
    }

    /**
     * Nom du média sans le préfixe de date ajouté à l'upload.
     */
    public static function cleanMediaName(string $filename): string
    {
        return preg_replace('/^\d{4}-\d{2}-\d{2}-\d{6}-/', '', basename($filename));
    }

    private function groups(ExperimentSession $session): array
    {
        return ExperimentSession::decodeJson($session->group_data, true) ?? [];
    }

    private function addParticipantFiles(ZipArchive $zip, string $folder): void
    {
        foreach ($this->sessions as $session) {
            $participantId = $session->participant_number;
            $zip->addFromString($folder . $participantId . '.csv', $this->participantContent($session, false));
            $zip->addFromString($folder . $participantId . '-comment.csv', $this->participantContent($session, true));
        }
    }

    private function zip(string $downloadName, callable $fill)
    {
        $tempDir = storage_path('app/temp');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $zipPath = $tempDir . '/export_' . uniqid() . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Could not create ZIP archive');
        }

        $fill($zip);

        if (file_exists($this->rScriptPath())) {
            $zip->addFile($this->rScriptPath(), self::R_SCRIPT_NAME);
        }

        $zip->close();

        return response()->download($zipPath, $downloadName)->deleteFileAfterSend();
    }

    private function fileName(string $prefix, string $extension): string
    {
        $label = $this->label !== null ? '_' . $this->label : '';

        return $prefix . $label . '_' . date('Y-m-d') . '.' . $extension;
    }

    private function rScriptPath(): string
    {
        return storage_path('app/scripts/' . self::R_SCRIPT_NAME);
    }
}
