<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminTwoFactor extends Model
{
    protected $table = 'admin_two_factor';

    protected $guarded = ['*'];

    protected $fillable = ['admin_id', 'encrypted_secret', 'confirmed_at', 'last_used_time_step', 'recovery_code_hashes'];

    protected $hidden = [
        'encrypted_secret',
        'recovery_code_hashes',
        'last_used_time_step',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_secret' => 'encrypted',
            'recovery_code_hashes' => 'array',
            'confirmed_at' => 'datetime',
            'last_used_time_step' => 'integer',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
