<?php

namespace App\Domains\Referral\Models;

use App\Models\User;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralAttribution extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'program_id',
        'referral_code_id',
        'referrer_user_id',
        'invitee_user_id',
        'attributed_at_utc',
        'expires_at_utc',
        'status',
        'fraud_flags',
    ];

    protected function casts(): array
    {
        return [
            'attributed_at_utc' => 'datetime',
            'expires_at_utc' => 'datetime',
            'fraud_flags' => 'array',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(ReferralProgram::class, 'program_id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id');
    }

    public function invitee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitee_user_id');
    }
}
