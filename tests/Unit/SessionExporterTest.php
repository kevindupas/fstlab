<?php

namespace Tests\Unit;

use App\Models\ExperimentSession;
use App\Services\SessionExporter;
use PHPUnit\Framework\TestCase;

class SessionExporterTest extends TestCase
{
    private function session(int $id, string $participant, array $groups): ExperimentSession
    {
        $session = new ExperimentSession();
        $session->id = $id;
        $session->participant_number = $participant;
        $session->setRawAttributes(array_merge($session->getAttributes(), [
            'group_data' => json_encode($groups),
        ]));

        return $session;
    }

    private function sessions(): \Illuminate\Support\Collection
    {
        return collect([
            $this->session(1, 'P-1', [
                ['elements' => [['url' => 'experiments/images/2025-01-02-120000-chien.png']], 'comment' => 'animaux'],
                ['elements' => [['url' => 'experiments/images/2025-01-02-120000-arbre.png']]],
            ]),
            $this->session(2, 'P-2', [
                ['elements' => [
                    ['url' => 'experiments/images/2025-01-02-120000-arbre.png'],
                    ['url' => 'experiments/images/2025-01-02-120000-chien.png'],
                ]],
            ]),
        ]);
    }

    public function test_matrix_lists_each_media_group_per_participant(): void
    {
        $content = (new SessionExporter($this->sessions(), ','))->matrixContent();

        $this->assertSame(",P-1,P-2\narbre.png,2,1\nchien.png,1,1\n", $content);
    }

    public function test_bom_is_only_added_on_request(): void
    {
        $withBom = (new SessionExporter($this->sessions(), ',', withBom: true))->matrixContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF,P-1", $withBom);
    }

    public function test_participant_files_with_and_without_comments(): void
    {
        $exporter = new SessionExporter($this->sessions(), "\t");
        $session = $this->sessions()->first();

        $this->assertSame("P-1\nchien.png\narbre.png\n", $exporter->participantContent($session, false));
        $this->assertSame("P-1\nchien.png\nanimaux\narbre.png\n\n", $exporter->participantContent($session, true));
    }

    public function test_reads_legacy_double_encoded_group_data(): void
    {
        $legacy = new ExperimentSession();
        $legacy->setRawAttributes(['group_data' => json_encode(json_encode([
            ['elements' => [['url' => 'x/2025-01-02-120000-chien.png']]],
        ]))]);
        $legacy->id = 3;
        $legacy->participant_number = 'P-3';

        $content = (new SessionExporter(collect([$legacy]), ','))->matrixContent();

        $this->assertSame(",P-3\nchien.png,1\n", $content);
    }
}
