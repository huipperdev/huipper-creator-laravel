<?php

namespace App\Domains\Configuration\Models;

use App\Support\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

class BrandConfiguration extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id',
        'version',
        'status',
        'app_name',
        'default_page_title',
        'meta_description',
        'primary_hex',
        'logo_light_path',
        'logo_dark_path',
        'square_mark_path',
        'favicon_path',
        'social_share_image_path',
        'support_email',
        'support_url',
        'footer_text',
        'light_tokens',
        'dark_tokens',
        'contrast_report',
        'created_by_user_id',
        'published_by_user_id',
        'published_at',
        'rollback_from_version',
        'change_note',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'light_tokens' => 'array',
            'dark_tokens' => 'array',
            'contrast_report' => 'array',
            'published_at' => 'datetime',
            'rollback_from_version' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicBrandingArray(): array
    {
        return [
            'version' => $this->version,
            'app_name' => $this->app_name,
            'default_page_title' => $this->default_page_title,
            'meta_description' => $this->meta_description,
            'primary_hex' => $this->primary_hex,
            'logo_light_url' => $this->logo_light_path,
            'logo_dark_url' => $this->logo_dark_path,
            'square_mark_url' => $this->square_mark_path,
            'favicon_url' => $this->favicon_path,
            'social_share_image_url' => $this->social_share_image_path,
            'support_email' => $this->support_email,
            'support_url' => $this->support_url,
            'footer_text' => $this->footer_text,
            'light_tokens' => $this->light_tokens,
            'dark_tokens' => $this->dark_tokens,
        ];
    }
}
