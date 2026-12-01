<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les sessions étaient enregistrées avec un double encodage JSON : la colonne
 * contenait une chaîne JSON ("[{...}]") au lieu du JSON lui-même ([{...}]).
 * On déballe ces valeurs ; "null" devient un vrai NULL. Idempotent : une
 * valeur déjà correcte n'est pas modifiée.
 */
return new class extends Migration
{
    private const COLUMNS = ['group_data', 'actions_log', 'errors_log', 'canvas_size'];

    public function up(): void
    {
        DB::table('experiment_sessions')
            ->select(array_merge(['id'], self::COLUMNS))
            ->orderBy('id')
            ->chunkById(200, function ($sessions) {
                foreach ($sessions as $session) {
                    $changes = [];

                    foreach (self::COLUMNS as $column) {
                        $raw = $session->{$column};
                        if ($raw === null) {
                            continue;
                        }

                        $outer = json_decode($raw);
                        if (!is_string($outer)) {
                            continue; // déjà au bon format
                        }

                        $inner = json_decode($outer);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            continue; // chaîne non JSON : on n'y touche pas
                        }

                        $changes[$column] = $inner === null
                            ? null
                            : json_encode($inner, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }

                    if ($changes) {
                        DB::table('experiment_sessions')->where('id', $session->id)->update($changes);
                    }
                }
            });
    }

    public function down(): void
    {
        // Retour à l'ancien format (chaîne JSON dans du JSON).
        DB::table('experiment_sessions')
            ->select(array_merge(['id'], self::COLUMNS))
            ->orderBy('id')
            ->chunkById(200, function ($sessions) {
                foreach ($sessions as $session) {
                    $changes = [];

                    foreach (self::COLUMNS as $column) {
                        $raw = $session->{$column};
                        $decoded = $raw === null ? null : json_decode($raw);
                        if (is_string($decoded)) {
                            continue; // déjà à l'ancien format
                        }
                        $changes[$column] = json_encode(json_encode($decoded));
                    }

                    DB::table('experiment_sessions')->where('id', $session->id)->update($changes);
                }
            });
    }
};
