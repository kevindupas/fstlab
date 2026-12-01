<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExperimentSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'experiment_id',
        'experiment_link_id',
        'participant_number',
        'token_hash',
        'group_data',
        'actions_log',
        'duration',
        'started_at',
        'completed_at',
        'status',
        'browser',
        'device_type',
        'operating_system',
        'screen_width',
        'screen_height',
        'notes',
        'feedback',
        'errors_log',
        'is_dark',
        'canvas_size',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'group_data' => 'array',
        'actions_log' => 'array',
        'errors_log' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'canvas_size' => 'array',
    ];

    /**
     * Vérifie le jeton secret remis au participant lors de son inscription.
     */
    public function hasValidToken(?string $token): bool
    {
        return $this->token_hash !== null
            && is_string($token)
            && $token !== ''
            && hash_equals($this->token_hash, hash('sha256', $token));
    }

    /**
     * Lit une colonne JSON (group_data, actions_log, errors_log, canvas_size).
     *
     * Les anciennes sessions étaient encodées deux fois (une chaîne JSON dans
     * du JSON) : on accepte les deux formats et on rend toujours la même forme,
     * des tableaux associatifs ($assoc) ou des objets stdClass.
     */
    public static function decodeJson(mixed $value, bool $assoc = false): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            return json_decode($value, $assoc);
        }

        return $assoc ? $value : json_decode(json_encode($value));
    }

    public function experiment()
    {
        return $this->belongsTo(Experiment::class);
    }

    public function experimentLink()
    {
        return $this->belongsTo(ExperimentLink::class);
    }

    public function accessRequests()
    {
        return $this->hasMany(ExperimentAccessRequest::class, 'experiment_id', 'experiment_id');
    }
}
