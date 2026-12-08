<?php

namespace Database\Seeders;

use App\Domains\Configuration\Models\PlatformSetting;
use App\Domains\Configuration\Services\BrandingService;
use App\Domains\Configuration\Services\MobileAppConnectionService;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\UserConsent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /** @var BrandingService $branding */
        $branding = app(BrandingService::class);
        $branding->bootstrapDefaultConfiguration();

        /** @var MobileAppConnectionService $mobileService */
        $mobileService = app(MobileAppConnectionService::class);
        $mobileService->ensureDefaultLocalClient();

        PlatformSetting::query()->firstOrCreate(
            ['setting_key' => 'content.upload_limits'],
            [
                'group_name' => 'content',
                'setting_value' => [
                    'max_image_bytes' => 20 * 1024 * 1024,
                    'max_video_bytes' => 2 * 1024 * 1024 * 1024,
                    'max_video_seconds' => 1800,
                    'max_images_per_post' => 10,
                    'max_story_photo_bytes' => 15 * 1024 * 1024,
                    'max_story_video_seconds' => 60,
                    'max_active_stories' => 20,
                ],
                'revision' => 1,
                'is_public_safe' => true,
                'apply_timing' => 'immediate',
            ]
        );

        PlatformSetting::query()->firstOrCreate(
            ['setting_key' => 'commerce.defaults'],
            [
                'group_name' => 'commerce',
                'setting_value' => [
                    'currency' => 'USD',
                    'min_subscription_minor' => 299,
                    'max_subscription_minor' => 49999,
                    'platform_commission_bps' => 2000,
                    'minimum_payout_minor' => 5000,
                    'settlement_hold_days' => 7,
                ],
                'revision' => 1,
                'is_public_safe' => false,
                'apply_timing' => 'future_transactions',
            ]
        );

        // Seed baseline mainstream categories
        $defaultCategories = [
            ['name' => 'Art & Illustration', 'slug' => 'art-illustration', 'sort_order' => 1],
            ['name' => 'Fitness & Wellness', 'slug' => 'fitness-wellness', 'sort_order' => 2],
            ['name' => 'Music & Audio', 'slug' => 'music-audio', 'sort_order' => 3],
            ['name' => 'Gaming & Tech', 'slug' => 'gaming-tech', 'sort_order' => 4],
            ['name' => 'Culinary & Lifestyle', 'slug' => 'culinary-lifestyle', 'sort_order' => 5],
        ];
        $firstCategory = null;
        foreach ($defaultCategories as $catData) {
            $cat = Category::query()->firstOrCreate(
                ['slug' => $catData['slug']],
                [
                    'name' => $catData['name'],
                    'sort_order' => $catData['sort_order'],
                    'is_active' => true,
                ]
            );
            $firstCategory ??= $cat;
        }

        // Safe local development fixtures only (never seeded in production)
        if (app()->environment(['local', 'testing'])) {
            $owner = User::query()->firstOrCreate(
                ['email_normalized' => 'admin@creatorplatform.local'],
                [
                    'display_name' => 'Platform Owner Admin',
                    'username' => 'platform_admin',
                    'email' => 'admin@creatorplatform.local',
                    'email_verified_at' => now()->utc(),
                    'password' => Hash::make('AdminLocal#2026!'),
                    'primary_role' => 'fan',
                    'account_state' => 'active',
                    'creator_review_state' => 'not_applied',
                ]
            );
            $owner->forceFill([
                'is_staff_admin' => true,
                'is_owner_admin' => true,
            ])->save();

            $creator = User::query()->firstOrCreate(
                ['email_normalized' => 'creator@creatorplatform.local'],
                [
                    'display_name' => 'Aria Rahman',
                    'username' => 'aria_creates',
                    'email' => 'creator@creatorplatform.local',
                    'email_verified_at' => now()->utc(),
                    'password' => Hash::make('CreatorLocal#2026!'),
                    'primary_role' => 'creator',
                    'account_state' => 'active',
                    'creator_review_state' => 'approved',
                ]
            );

            CreatorProfile::query()->firstOrCreate(
                ['user_id' => $creator->id],
                [
                    'primary_category_id' => $firstCategory?->id,
                    'headline' => 'Digital illustrator & behind-the-scenes studio process',
                    'bio' => 'Sharing weekly illustration breakdowns, timelapse videos, and live Q&A sessions.',
                    'profile_mode' => 'free',
                    'is_verified_badge' => true,
                    'verification_badge_note' => 'Verified seed creator profile',
                    'is_featured' => true,
                ]
            );

            UserConsent::query()->firstOrCreate(
                ['user_id' => $creator->id, 'consent_type' => 'community_rules'],
                ['policy_version' => '2026.12.1', 'accepted' => true, 'recorded_at' => now()->utc()]
            );

            User::query()->firstOrCreate(
                ['email_normalized' => 'fan@creatorplatform.local'],
                [
                    'display_name' => 'Rafiul Karim',
                    'username' => 'rafiul_fan',
                    'email' => 'fan@creatorplatform.local',
                    'email_verified_at' => now()->utc(),
                    'password' => Hash::make('FanLocal#2026!'),
                    'primary_role' => 'fan',
                    'account_state' => 'active',
                    'creator_review_state' => 'not_applied',
                ]
            );
        }

        $this->call(PilotPlatformSeeder::class);
    }
}
