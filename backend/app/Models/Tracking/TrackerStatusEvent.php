<?php

namespace App\Models\Tracking;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackerStatusEvent extends Model
{
    use HasFactory;

    protected $table = 'tracker_status_events';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'effective_date' => 'date',
        ];
    }

    public function tracker(): BelongsTo
    {
        return $this->belongsTo(Tracker::class, 'tracker_id');
    }
}
