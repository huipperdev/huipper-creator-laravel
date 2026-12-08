<?php

namespace App\Domains\Ledger\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'account_code',
        'account_type',
        'owner_user_id',
        'currency',
        'balance_minor',
    ];

    protected function casts(): array
    {
        return [
            'owner_user_id' => 'integer',
            'balance_minor' => 'integer',
        ];
    }
}
