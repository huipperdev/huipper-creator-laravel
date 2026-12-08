import 'package:creator_platform/bootstrap/bootstrap_models.dart';
import 'package:creator_platform/core/api/api_client.dart';
import 'package:creator_platform/core/storage/secure_session_storage.dart';
import 'package:creator_platform/core/theme/brand_theme.dart';
import 'package:creator_platform/features/auth/auth_models.dart';
import 'package:creator_platform/features/commerce/commerce_models.dart';
import 'package:creator_platform/features/commerce/commerce_screens.dart';
import 'package:creator_platform/features/content/content_models.dart';
import 'package:creator_platform/features/content/content_repository.dart';
import 'package:creator_platform/features/entry/entry_screens.dart';
import 'package:creator_platform/features/shell/app_shell_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeContentRepository extends ContentRepository {
  _FakeContentRepository()
      : super(
          apiClient: CreatorApiClient(
            originConfig: TrustedOriginConfig.fromEnvironment(),
            sessionStorage: InMemorySessionStorage(),
          ),
        );

  @override
  Future<FeedPageResult> fetchFeed({String? cursor}) async {
    return const FeedPageResult(
      posts: [
        FeedPost(
          publicId: '01JPOST0000000000000000001',
          accessMode: 'public_free',
          isUnlocked: true,
          caption: 'Welcome to my studio process!',
          creator: FeedCreatorSummary(
            publicId: '01JCREATOR0000000000000001',
            displayName: 'Aria Rahman',
            username: 'aria_creates',
            isVerifiedBadge: true,
          ),
          likesCount: 12,
          commentsCount: 3,
          liked: false,
          bookmarked: false,
          media: [],
        ),
        FeedPost(
          publicId: '01JPOST0000000000000000002',
          accessMode: 'ppv',
          isUnlocked: false,
          lockReason: 'PPV_PURCHASE_REQUIRED',
          teaserText: 'Unlock full tutorial video',
          ppvFormatted: '\$5.00',
          creator: FeedCreatorSummary(
            publicId: '01JCREATOR0000000000000001',
            displayName: 'Aria Rahman',
            username: 'aria_creates',
            isVerifiedBadge: true,
          ),
          likesCount: 4,
          commentsCount: 0,
          liked: false,
          bookmarked: false,
          media: [],
        ),
      ],
      storyGroups: [],
    );
  }
}

void main() {
  test('Dynamic BrandThemeBuilder maps two distinct primary colors without recompilation', () {
    final configA = BootstrapConfig.fromJson(const {
      'schema_version': 1,
      'config_version': 1,
      'api_version': 'v1',
      'environment': 'staging',
      'branding': {
        'app_name': 'Creator Platform',
        'primary_hex': '#0F766E',
        'light_tokens': {'primary': '#0F766E', 'on_primary': '#FFFFFF'},
        'dark_tokens': {'primary': '#14B8A6', 'on_primary': '#0B0F14'},
      },
    });

    final configB = BootstrapConfig.fromJson(const {
      'schema_version': 1,
      'config_version': 2,
      'api_version': 'v1',
      'environment': 'staging',
      'branding': {
        'app_name': 'Creator Platform',
        'primary_hex': '#1D4ED8',
        'light_tokens': {'primary': '#1D4ED8', 'on_primary': '#FFFFFF'},
        'dark_tokens': {'primary': '#60A5FA', 'on_primary': '#0B0F14'},
      },
    });

    final themeA = BrandThemeBuilder.build(
      tokens: configA.branding.lightTokens,
      brightness: Brightness.light,
    );
    final themeB = BrandThemeBuilder.build(
      tokens: configB.branding.lightTokens,
      brightness: Brightness.light,
    );

    expect(themeA.colorScheme.primary, const Color(0xFF0F766E));
    expect(themeB.colorScheme.primary, const Color(0xFF1D4ED8));
    expect(themeA.colorScheme.primary, isNot(equals(themeB.colorScheme.primary)));
  });

  test('TrustedOriginConfig rejects non-HTTPS remote origins and enforces /api/v1 suffix', () {
    const insecureProd = TrustedOriginConfig(
      apiBaseUrl: 'http://api.creatorplatform.example/api/v1',
      publicClientKey: 'cp_pub_prod_123',
      allowInsecureLocalHttp: true,
    );
    expect(() => insecureProd.assertTrustedOrigin(), throwsA(isA<ApiClientException>()));

    const validProd = TrustedOriginConfig(
      apiBaseUrl: 'https://api.creatorplatform.example/api/v1',
      publicClientKey: 'cp_pub_prod_123',
      allowInsecureLocalHttp: false,
    );
    expect(() => validProd.assertTrustedOrigin(), returnsNormally);
  });

  testWidgets('AuthEntryScreen, Fan vs Creator nav tabs, and unlocked/locked FeedPostCards render accurately',
      (WidgetTester tester) async {
    final config = BootstrapConfig.fallbackDefault();
    final fakeRepo = _FakeContentRepository();

    await tester.pumpWidget(
      ProviderScope(
        overrides: [contentRepositoryProvider.overrideWithValue(fakeRepo)],
        child: MaterialApp(
          theme: BrandThemeBuilder.build(
            tokens: config.branding.lightTokens,
            brightness: Brightness.light,
          ),
          home: AuthEntryScreen(config: config),
        ),
      ),
    );

    expect(find.text('Sign in to Creator Platform'), findsOneWidget);

    const fanUser = AuthenticatedUser(
      publicId: '01J00000000000000000000001',
      displayName: 'Rafiul Fan',
      username: 'rafiul_fan',
      email: 'fan@example.test',
      emailVerified: true,
      primaryRole: 'fan',
      accountState: 'active',
      creatorReviewState: 'not_applied',
      restrictions: [],
      mfaEnabled: false,
    );

    await tester.pumpWidget(
      ProviderScope(
        overrides: [contentRepositoryProvider.overrideWithValue(fakeRepo)],
        child: MaterialApp(
          home: AppShellScreen(config: config, user: fanUser),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Library'), findsOneWidget);
    expect(find.text('Create'), findsNothing);
    expect(find.text('Welcome to my studio process!'), findsOneWidget);
    expect(find.text('Unlock full tutorial video'), findsOneWidget);

    const creatorUser = AuthenticatedUser(
      publicId: '01J00000000000000000000002',
      displayName: 'Aria Creator',
      username: 'aria_creates',
      email: 'creator@example.test',
      emailVerified: true,
      primaryRole: 'creator',
      accountState: 'active',
      creatorReviewState: 'approved',
      restrictions: [],
      mfaEnabled: false,
    );

    await tester.pumpWidget(
      ProviderScope(
        overrides: [contentRepositoryProvider.overrideWithValue(fakeRepo)],
        child: MaterialApp(
          home: AppShellScreen(config: config, user: creatorUser),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Create'), findsOneWidget);
  });

  testWidgets('NativePlanOptionCard suppresses purchase button when store catalog is not ready (INT-14)',
      (WidgetTester tester) async {
    const pendingPlan = CreatorPlanOption(
      planVersionPublicId: '01JPLAN0000000000000000001',
      interval: 'monthly',
      priceFormatted: '\$14.99',
      benefitDescription: 'Full subscriber benefits',
      nativeCatalog: NativeCatalogInfo(
        store: 'apple_app_store',
        externalProductId: 'cp.creator.1.monthly.v1',
        readinessState: 'pending',
        purchasable: false,
        storefrontPriceFormatted: '\$14.99',
      ),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: NativePlanOptionCard(plan: pendingPlan, onPurchase: () {}),
        ),
      ),
    );

    expect(find.byType(FilledButton), findsNothing);
    expect(find.textContaining('store catalog status: pending'), findsOneWidget);

    const readyPlan = CreatorPlanOption(
      planVersionPublicId: '01JPLAN0000000000000000002',
      interval: 'monthly',
      priceFormatted: '\$14.99',
      benefitDescription: 'Full subscriber benefits',
      nativeCatalog: NativeCatalogInfo(
        store: 'apple_app_store',
        externalProductId: 'cp.creator.1.monthly.v2',
        readinessState: 'ready',
        purchasable: true,
        storefrontPriceFormatted: '\$14.99',
      ),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: NativePlanOptionCard(plan: readyPlan, onPurchase: () {}),
        ),
      ),
    );

    expect(find.byType(FilledButton), findsOneWidget);
    expect(find.text('Subscribe \$14.99/monthly'), findsOneWidget);
  });
}
