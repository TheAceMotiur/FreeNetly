<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One run of a cron job: start, end, exit code and the last output lines.
 *
 * @property int $id
 * @property int $cron_job_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property int|null $exit_code
 * @property string|null $output
 * @property Carbon|null $created_at
 */
#[Fillable(['cron_job_id', 'started_at', 'finished_at', 'exit_code', 'output', 'created_at'])]
class CronRun extends Model
{
    public $timestamps = false;

    protected $table = 'cron_runs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'exit_code' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CronJob, covariant $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(CronJob::class, 'cron_job_id');
    }

    public function failed(): bool
    {
        return $this->exit_code !== null && $this->exit_code !== 0;
    }
}
