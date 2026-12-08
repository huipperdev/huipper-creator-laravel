<?php

namespace Database\Seeders;

use App\Domains\Commerce\Services\CommerceCheckoutAndBillingService;
use App\Domains\Content\Models\Post;
use App\Domains\Engagement\Services\NotificationAndSupportService;
use App\Domains\Messaging\Services\MessagingService;
use App\Domains\Operations\Services\IntegrationSecretsService;
use App\Domains\Referral\Services\ReferralProgramService;
use App\Domains\Social\Services\SocialGraphService;
use App\Domains\Subscription\Models\SubscriptionPlanVersion;
use App\Domains\Subscription\Services\SubscriptionPlanAndCatalogService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * PRD M6: Realistic, 100% idempotent pilot fixture seeder for local/staging walkthroughs.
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

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $creator = User::query()->where('username', 'aria_creates')->first();
        $fan = User::query()->where('username', 'rafiul_fan')->first();
        if ($creator === null || $fan === null) {
            return;
        }

        // 1. Seed Weekly + Monthly Subscription Plans
        if ($creator->creatorProfile !== null) {
            if (SubscriptionPlanVersion::query()->where('creator_user_id', $creator->id)->where('status', 'active')->doesntExist()) {
                app(SubscriptionPlanAndCatalogService::class)->upsertCreatorPlan($creator, [
                    'weekly_price_minor' => 499,
                    'monthly_price_minor' => 1499,
                    'currency' => 'USD',
                ]);
            }
        }

        // 2. Seed sample Public, Subscribers-Only, and PPV posts (idempotent by access_mode check)
        $samplePosts = [
            [
                'access_mode' => 'public_free',
                'caption' => 'Welcome to my studio! Here is a public preview of this week\'s illustration workflow and brush settings.',
                'teaser_text' => 'Public studio preview & brush settings.',
                'ppv_price_minor' => null,
            ],
            [
                'access_mode' => 'subscribers',
                'caption' => '[Subscribers Only] Full high-res layered PSD breakdown and weekly Q&A replay notes.',
                'teaser_text' => 'Subscribe to unlock weekly layered PSD breakdowns.',
                'ppv_price_minor' => null,
            ],
            [
                'access_mode' => 'ppv',
                'caption' => '[PPV Masterclass] Complete 45-minute character lighting workshop + source brushes.',
                'teaser_text' => '45-minute character lighting workshop (one-time unlock).',
                'ppv_price_minor' => 799,
            ],
        ];

        foreach ($samplePosts as $sample) {
            $exists = Post::query()
                ->where('creator_user_id', $creator->id)
                ->where('access_mode', $sample['access_mode'])
                ->exists();

            if (! $exists) {
                Post::query()->create([
                    'creator_user_id' => $creator->id,
                    'access_mode' => $sample['access_mode'],
                    'state' => 'published',
                    'caption' => $sample['caption'],
                    'teaser_text' => $sample['teaser_text'],
                    'ppv_price_minor' => $sample['ppv_price_minor'],
                    'ppv_currency' => 'USD',
                    'published_at_utc' => now()->utc(),
                ]);
            }
        }

        // 3. Seed Follow, Referral Code & Starter Conversation
        app(SocialGraphService::class)->follow($fan, $creator);
        app(ReferralProgramService::class)->getOrCreateCode($fan);

        $messaging = app(MessagingService::class);
        $conv = $messaging->openOrGetConversation($fan, $creator);
        if ($conv->messages()->count() === 0) {
            $messaging->sendMessage($creator, $conv, [
                'body' => 'Hey! Thanks for following my studio. Feel free to ask any questions about upcoming tutorials.',
                'client_message_uuid' => (string) Str::uuid(),
            ]);
        }
    }
}
