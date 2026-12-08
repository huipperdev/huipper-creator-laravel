<?php

namespace App\Domains\Engagement\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'template_key',
        'subject',
        'body_html',
        'body_text',
        'version',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
        ];
    }
}
