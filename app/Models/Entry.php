<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Entry extends Model
{
    protected $table = 'entries';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $attributes = [
        'track' => 'scratch',
        'mode' => 'lomba',
        'limit_minutes' => 30,
        'answers' => '{}',
        'revision' => 0,
        'current_mission' => 0,
    ];

    protected $fillable = [
        'code',
        'name',
        'track',
        'mode',
        'limit_minutes',
        'started',
        'finished',
        'answers',
        'revision',
        'score',
        'checks',
        'current_mission',
        'mission_times',
    ];

    protected function casts(): array
    {
        return [
            'limit_minutes' => 'integer',
            'started' => 'integer',
            'finished' => 'integer',
            'answers' => 'array',
            'revision' => 'integer',
            'score' => 'integer',
            'checks' => 'array',
            'current_mission' => 'integer',
            'mission_times' => 'array',
        ];
    }
}
