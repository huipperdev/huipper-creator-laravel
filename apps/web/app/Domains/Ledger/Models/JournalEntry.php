<?php

namespace App\Domains\Ledger\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    use HasPublicUlid;

    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'currency',
        'entry_type',
        'reference_type',
        'reference_id',
        'correlation_id',
        'description',
        'reverses_entry_id',
        'actor_user_id',
        'posted_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'reference_id' => 'integer',
            'posted_at_utc' => 'datetime',
        ];
    }
}
