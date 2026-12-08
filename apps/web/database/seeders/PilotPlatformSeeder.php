<?php

namespace Database\Seeders;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Content\Models\MediaAsset;
use App\Domains\Content\Models\Post;
use App\Domains\Content\Models\Story;
use App\Domains\Creator\Models\Category;
use App\Domains\Creator\Models\CreatorApplication;
use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Engagement\Models\NotificationRecord;
use App\Domains\Engagement\Models\SupportTicket;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Operations\Services\IntegrationSecretsService;
use App\Domains\Operations\Services\PluginAndThemeManagerService;
use App\Domains\Realtime\Models\LiveSession;
use App\Domains\Realtime\Services\AgoraRtcService;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Domains\Social\Models\Comment;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * PRD M6: Realistic, 100% idempotent pilot & dummy fixture seeder for local/staging walkthroughs.
 */
class PilotPlatformSeeder extends Seeder
{
    public function run(): void
    {
        app(CommerceCheckoutAndBillingService::class)->ensureDefaultGateways();
        app(ReferralProgramService::class)->ensureDefaultProgram();
        app(NotificationAndSupportService::class)->ensureDefaultCmsPages();
        app(NotificationAndSupportService::class)->ensureDefaultEmailTemplates();
        app(IntegrationSecretsService::class)->ensureDefaultProviders();
        app(PluginAndThemeManagerService::class)->ensureDefaultPlugins();
        app(PluginAndThemeManagerService::class)->ensureDefaultThemes();

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $categories = Category::query()->pluck('id', 'slug');
        $plansService = app(SubscriptionPlanAndCatalogService::class);
        $socialGraph = app(SocialGraphService::class);
        $messaging = app(MessagingService::class);
        $referrals = app(ReferralProgramService::class);
        $engagement = app(NotificationAndSupportService::class);
        $rtc = app(AgoraRtcService::class);

        // 1. Dummy Approved Creators (5 total across all mainstream categories)
        $creatorSpecs = [
            [
                'email' => 'creator@creatorplatform.local',
                'username' => 'aria_creates',
                'display_name' => 'Aria Rahman',
                'category_slug' => 'art-illustration',
                'headline' => 'Digital illustrator & behind-the-scenes studio process',
                'bio' => 'Sharing weekly illustration breakdowns, timelapse videos, and live Q&A sessions.',
                'weekly_minor' => 499,
                'monthly_minor' => 1499,
                'posts' => [
                    ['access_mode' => 'public_free', 'caption' => 'Welcome to my studio! Here is a public preview of this week\'s illustration workflow and brush settings.', 'teaser' => 'Public studio preview & brush settings.', 'ppv' => null, 'tags' => ['illustration', 'brushes', 'tutorial']],
                    ['access_mode' => 'followers_free', 'caption' => 'Follower bonus: my color palette cheatsheet for warm sunset lighting.', 'teaser' => 'Follow to unlock color palette notes.', 'ppv' => null, 'tags' => ['color', 'lighting']],
                    ['access_mode' => 'subscribers', 'caption' => '[Subscribers Only] Full high-res layered PSD breakdown and weekly Q&A replay notes.', 'teaser' => 'Subscribe to unlock weekly layered PSD breakdowns.', 'ppv' => null, 'tags' => ['psd', 'exclusive']],
                    ['access_mode' => 'ppv', 'caption' => '[PPV Masterclass] Complete 45-minute character lighting workshop + source brushes.', 'teaser' => '45-minute character lighting workshop (one-time unlock).', 'ppv' => 799, 'tags' => ['masterclass', 'ppv']],
                ],
                'story_caption' => 'Sketching tonight\'s character pose live in the studio!',
            ],
            [
                'email' => 'tariq@creatorplatform.local',
                'username' => 'tariq_fit',
                'display_name' => 'Tariq Hasan',
                'category_slug' => 'fitness-wellness',
                'headline' => 'Strength coach, mobility routines & sustainable nutrition',
                'bio' => 'Evidence-based 30-minute home & gym programs, form reviews, and weekly mobility flows.',
                'weekly_minor' => 599,
                'monthly_minor' => 1799,
                'posts' => [
                    ['access_mode' => 'public_free', 'caption' => '5-minute morning shoulder & thoracic mobility warmup you can do before any desk day or lift.', 'teaser' => 'Free 5-minute mobility warmup.', 'ppv' => null, 'tags' => ['mobility', 'warmup', 'fitness']],
                    ['access_mode' => 'subscribers', 'caption' => '[Subscribers Only] Week 4 Hypertrophy Upper/Lower split with progressive overload tracker.', 'teaser' => 'Full 4-day training split for subscribers.', 'ppv' => null, 'tags' => ['hypertrophy', 'program']],
                    ['access_mode' => 'ppv', 'caption' => '[PPV Guide] Complete 8-Week Kettlebell Conditioning Blueprint + video cues.', 'teaser' => '8-Week Kettlebell Blueprint (one-time unlock).', 'ppv' => 999, 'tags' => ['kettlebell', 'conditioning']],
                ],
                'story_caption' => 'Post-session stretch & protein oats check-in.',
            ],
            [
                'email' => 'nabila@creatorplatform.local',
                'username' => 'nabila_beats',
                'display_name' => 'Nabila Chowdhury',
                'category_slug' => 'music-audio',
                'headline' => 'Lo-fi producer, synth sound design & vocal mixing',
                'bio' => 'Weekly Ableton stems, royalty-free drum kits, and cozy live beat-making streams.',
                'weekly_minor' => 499,
                'monthly_minor' => 1299,
                'posts' => [
                    ['access_mode' => 'public_free', 'caption' => 'How I layer vinyl crackle and Rhodes chords without muddying the low-mids.', 'teaser' => 'Quick lo-fi mixing tip.', 'ppv' => null, 'tags' => ['lofi', 'mixing', 'ableton']],
                    ['access_mode' => 'subscribers', 'caption' => '[Subscribers Only] Download this month\'s 24-bit Analog Tape Drum Kit (40 one-shots).', 'teaser' => 'Monthly analog drum kit for subscribers.', 'ppv' => null, 'tags' => ['samples', 'drums']],
                    ['access_mode' => 'ppv', 'caption' => '[PPV Pack] Full Ableton Project File + Stems for "Dhaka Midnight Rain".', 'teaser' => 'Complete Ableton project & stems.', 'ppv' => 699, 'tags' => ['stems', 'project']],
                ],
                'story_caption' => 'Going live in 10 minutes for a cozy lo-fi beat breakdown!',
            ],
            [
                'email' => 'sami@creatorplatform.local',
                'username' => 'dev_sami',
                'display_name' => 'Samiul Islam',
                'category_slug' => 'gaming-tech',
                'headline' => 'Indie game dev, shaders & desk setup deep dives',
                'bio' => 'Building cozy 2D/3D indie games in public with weekly devlogs and shader code walkthroughs.',
                'weekly_minor' => 699,
                'monthly_minor' => 1999,
                'posts' => [
                    ['access_mode' => 'public_free', 'caption' => 'Devlog #14: Optimizing our isometric water shader to run at a locked 120 FPS on mid-range GPUs.', 'teaser' => 'Isometric water shader optimization devlog.', 'ppv' => null, 'tags' => ['gamedev', 'shaders', 'devlog']],
                    ['access_mode' => 'followers_free', 'caption' => 'Follower perk: My full 2026 minimalist coding & streaming desk gear list.', 'teaser' => 'Follow to view desk setup gear list.', 'ppv' => null, 'tags' => ['setup', 'tech']],
                    ['access_mode' => 'subscribers', 'caption' => '[Subscribers Only] Early playable alpha build v0.4 + source shader graph download.', 'teaser' => 'Playable alpha build for subscribers.', 'ppv' => null, 'tags' => ['alpha', 'indiegame']],
                ],
                'story_caption' => 'Testing controller haptics on the new boss arena.',
            ],
            [
                'email' => 'maya@creatorplatform.local',
                'username' => 'chef_maya',
                'display_name' => 'Maya Sultana',
                'category_slug' => 'culinary-lifestyle',
                'headline' => 'Modern South Asian home cooking & 20-minute weeknight meals',
                'bio' => 'Tested family recipes, spice-blending guides, and Sunday meal-prep walkthroughs.',
                'weekly_minor' => 399,
                'monthly_minor' => 1199,
                'posts' => [
                    ['access_mode' => 'public_free', 'caption' => 'Crispy Garlic Chili Tofu Bowl in 18 minutes — exact sauce ratios in the caption!', 'teaser' => '18-minute crispy chili tofu recipe.', 'ppv' => null, 'tags' => ['recipes', 'weeknight', 'cooking']],
                    ['access_mode' => 'subscribers', 'caption' => '[Subscribers Only] Printable 5-Day Spice-Forward Meal Prep Menu + grocery list.', 'teaser' => 'Weekly meal prep menu & grocery list.', 'ppv' => null, 'tags' => ['mealprep', 'spices']],
                    ['access_mode' => 'ppv', 'caption' => '[PPV Workshop] Mastering Slow-Cooked Biryani & Homemade Garam Masala (HD Video + PDF).', 'teaser' => 'Biryani & Garam Masala masterclass.', 'ppv' => 899, 'tags' => ['biryani', 'workshop']],
                ],
                'story_caption' => 'Toasting whole cardamom & cinnamon for Sunday\'s batch!',
            ],
        ];

        $seededCreators = [];
        foreach ($creatorSpecs as $spec) {
            $creator = User::query()->firstOrCreate(
                ['email_normalized' => strtolower($spec['email'])],
                [
                    'display_name' => $spec['display_name'],
                    'username' => $spec['username'],
                    'email' => $spec['email'],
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
                    'primary_category_id' => $categories[$spec['category_slug']] ?? $categories->first(),
                    'headline' => $spec['headline'],
                    'bio' => $spec['bio'],
                    'profile_mode' => 'free',
                    'allow_free_fan_messages' => true,
                    'paid_message_send_price_minor' => 500,
                    'paid_message_currency' => 'USD',
                    'calls_enabled' => true,
                    'calls_access_mode' => 'all_followers',
                    'is_verified_badge' => true,
                    'verification_badge_note' => 'Verified pilot creator profile',
                    'is_featured' => true,
                ]
            );

            if (SubscriptionPlanVersion::query()->where('creator_user_id', $creator->id)->where('status', 'active')->doesntExist()) {
                $plansService->upsertCreatorPlan($creator, [
                    'weekly_price_minor' => $spec['weekly_minor'],
                    'monthly_price_minor' => $spec['monthly_minor'],
                    'currency' => 'USD',
                ]);
            }

            foreach ($spec['posts'] as $p) {
                $exists = Post::query()
                    ->where('creator_user_id', $creator->id)
                    ->where('caption', $p['caption'])
                    ->exists();

                if (! $exists) {
                    Post::query()->create([
                        'creator_user_id' => $creator->id,
                        'category_id' => $categories[$spec['category_slug']] ?? $categories->first(),
                        'access_mode' => $p['access_mode'],
                        'state' => 'published',
                        'caption' => $p['caption'],
                        'teaser_text' => $p['teaser'],
                        'tags' => $p['tags'],
                        'ppv_price_minor' => $p['ppv'],
                        'ppv_currency' => 'USD',
                        'published_at_utc' => now()->utc()->subHours(random_int(1, 72)),
                    ]);
                }
            }

            // Seed an active 24h story with a real private PNG MediaAsset if creator doesn't have one
            if (Story::query()->where('creator_user_id', $creator->id)->where('expires_at_utc', '>', now()->utc())->doesntExist()) {
                $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
                $path = "private/seed/{$creator->username}_story.png";
                Storage::disk('local')->put($path, $pngBytes);

                $media = MediaAsset::query()->create([
                    'owner_user_id' => $creator->id,
                    'purpose' => 'story',
                    'detected_mime' => 'image/png',
                    'media_kind' => 'image',
                    'source_bytes' => strlen($pngBytes),
                    'derivative_bytes' => strlen($pngBytes),
                    'sha256_checksum' => hash('sha256', $pngBytes),
                    'width' => 1,
                    'height' => 1,
                    'private_original_path' => $path,
                    'private_derivative_path' => $path,
                    'alt_text' => $spec['story_caption'],
                    'exif_stripped' => true,
                    'processing_state' => 'ready',
                    'moderation_state' => 'approved',
                ]);

                Story::query()->create([
                    'creator_user_id' => $creator->id,
                    'media_asset_id' => $media->id,
                    'caption' => $spec['story_caption'],
                    'access_mode' => 'public_free',
                    'state' => 'published',
                    'published_at_utc' => now()->utc()->subMinutes(random_int(15, 180)),
                    'expires_at_utc' => now()->utc()->addHours(22),
                    'archive_until_utc' => now()->utc()->addDays(30),
                ]);
            }

            $seededCreators[$spec['username']] = $creator;
        }

        // 2. Dummy Fan Accounts
        $fanSpecs = [
            ['email' => 'fan@creatorplatform.local', 'username' => 'rafiul_fan', 'display_name' => 'Rafiul Karim'],
            ['email' => 'farhana@creatorplatform.local', 'username' => 'farhana_k', 'display_name' => 'Farhana Kabir'],
            ['email' => 'zayed@creatorplatform.local', 'username' => 'zayed_m', 'display_name' => 'Zayed Mahmud'],
            ['email' => 'linnea@creatorplatform.local', 'username' => 'linnea_s', 'display_name' => 'Linnea Sen'],
        ];

        $seededFans = [];
        foreach ($fanSpecs as $f) {
            $fan = User::query()->firstOrCreate(
                ['email_normalized' => strtolower($f['email'])],
                [
                    'display_name' => $f['display_name'],
                    'username' => $f['username'],
                    'email' => $f['email'],
                    'email_verified_at' => now()->utc(),
                    'password' => Hash::make('FanLocal#2026!'),
                    'primary_role' => 'fan',
                    'account_state' => 'active',
                    'creator_review_state' => 'not_applied',
                ]
            );
            $referrals->getOrCreateCode($fan);
            $seededFans[$f['username']] = $fan;
        }

        // 3. Pending Creator Application (for Admin /admin/creators review queue)
        $applicant = $seededFans['linnea_s'];
        if (CreatorApplication::query()->where('user_id', $applicant->id)->doesntExist()) {
            CreatorApplication::query()->create([
                'user_id' => $applicant->id,
                'requested_display_name' => 'Linnea Watercolor Studio',
                'requested_username' => 'linnea_paints',
                'category_id' => $categories['art-illustration'] ?? $categories->first(),
                'bio' => 'Botanical watercolor tutorials, pigment reviews, and monthly paint-along livestreams.',
                'country_code' => 'US',
                'status' => 'pending',
                'submitted_at_utc' => now()->utc()->subHours(4),
            ]);
            $applicant->update(['creator_review_state' => 'pending']);
        }

        // 4. Social Graph: Follows, Likes, Bookmarks & Comments
        $rafiul = $seededFans['rafiul_fan'];
        $farhana = $seededFans['farhana_k'];
        $zayed = $seededFans['zayed_m'];

        foreach (['aria_creates', 'tariq_fit', 'nabila_beats', 'dev_sami', 'chef_maya'] as $cName) {
            $socialGraph->follow($rafiul, $seededCreators[$cName]);
        }
        foreach (['aria_creates', 'chef_maya', 'nabila_beats'] as $cName) {
            $socialGraph->follow($farhana, $seededCreators[$cName]);
        }
        foreach (['dev_sami', 'tariq_fit'] as $cName) {
            $socialGraph->follow($zayed, $seededCreators[$cName]);
        }

        $publicPosts = Post::query()->where('access_mode', 'public_free')->limit(5)->get();
        foreach ($publicPosts as $post) {
            $socialGraph->setPostLike($rafiul, $post, true);
            $socialGraph->setPostLike($farhana, $post, true);
            $socialGraph->setPostBookmark($rafiul, $post, true);

            if (Comment::query()->where('post_id', $post->id)->doesntExist()) {
                $socialGraph->addComment($farhana, $post, 'Super helpful breakdown — excited for the next drop!');
                $socialGraph->addComment($rafiul, $post, 'Bookmarked this right away, thank you for sharing!');
            }
        }

        // 5. Conversations & Messages (standard + Mode A locked creator message)
        $aria = $seededCreators['aria_creates'];
        $conv = $messaging->openOrGetConversation($rafiul, $aria);
        if ($conv->messages()->count() === 0) {
            $messaging->sendMessage($aria, $conv, [
                'body' => 'Hey Rafiul! Thanks for following my studio. Feel free to ask any questions about upcoming tutorials.',
                'client_message_uuid' => (string) Str::uuid(),
            ]);
            $messaging->sendMessage($rafiul, $conv, [
                'body' => 'Loved the sunset palette post! Do you share custom Procreate brushes too?',
                'client_message_uuid' => (string) Str::uuid(),
            ]);
            $messaging->sendMessage($aria, $conv, [
                'body' => 'Yes! Here is my private 2026 Procreate & Photoshop Master Brush Bundle download link.',
                'is_locked' => true,
                'unlock_price_minor' => 499,
                'client_message_uuid' => (string) Str::uuid(),
            ]);
        }

        // 6. Active Agora Live Session (so /live & Flutter Live Now have a live demo stream)
        $nabila = $seededCreators['nabila_beats'];
        if (LiveSession::query()->where('creator_user_id', $nabila->id)->where('status', 'live')->doesntExist()) {
            $rtc->startLiveSession($nabila, 'Late Night Lo-Fi Beat Breakdown & Q&A', 'public');
        }

        // 7. Sample Support Ticket & Notification
        if (SupportTicket::query()->where('user_id', $farhana->id)->doesntExist()) {
            $engagement->createSupportTicket($farhana, [
                'category' => 'billing',
                'subject' => 'Question about switching from weekly to monthly plan',
                'body' => 'Hi support team! If I upgrade from a weekly subscription to monthly, does my access stay uninterrupted?',
            ]);
        }

        if (NotificationRecord::query()->where('user_id', $rafiul->id)->doesntExist()) {
            NotificationRecord::query()->create([
                'user_id' => $rafiul->id,
                'category' => 'live_call',
                'title' => '@nabila_beats is live now!',
                'body' => 'Late Night Lo-Fi Beat Breakdown & Q&A has started.',
                'action_url' => '/live',
            ]);
        }
    }
}
