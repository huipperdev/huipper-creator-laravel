import 'dart:async';
import 'dart:io' show Platform;
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../bootstrap/bootstrap_models.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../../core/realtime/reverb_socket_client.dart';
import '../account/account_settings_and_legal_screens.dart';
import '../account/creator_studio_management_screens.dart';
import '../account/secondary_screens.dart';
import '../auth/auth_controller.dart';
import '../auth/auth_models.dart';
import '../commerce/commerce_screens.dart';
import '../communication/communication_screens.dart';
import '../communication/mobile_rtc_stage_screen.dart';
import '../content/creator_and_post_detail_screens.dart';
import '../content/feed_discover_views.dart';

class AppShellScreen extends ConsumerStatefulWidget {
  const AppShellScreen({
    super.key,
    required this.config,
    required this.user,
  });

  final BootstrapConfig config;
  final AuthenticatedUser user;

  @override
  ConsumerState<AppShellScreen> createState() => _AppShellScreenState();
}

class _AppShellScreenState extends ConsumerState<AppShellScreen> {
  int _selectedIndex = 0;
  bool _softUpdateDismissed = false;
  int _nativeBuildNumber = const int.fromEnvironment('CP_BUILD_NUMBER', defaultValue: 1);
  ReverbSocketClient? _reverb;
  StreamSubscription<ReverbEvent>? _reverbSub;

  bool get _hasRecommendedUpdate {
    if (_softUpdateDismissed || kIsWeb) return false;
    try {
      if (Platform.isIOS) {
        return _nativeBuildNumber < widget.config.appVersions.recommendedIosBuild;
      }
      if (Platform.isAndroid) {
        return _nativeBuildNumber < widget.config.appVersions.recommendedAndroidBuild;
      }
    } catch (_) {}
    return false;
  }

  @override
  void initState() {
    super.initState();
    _resolveBuildNumber();
    _connectUserRealtime();
  }

  Future<void> _resolveBuildNumber() async {
    if (kIsWeb) return;
    try {
      final info = await PackageInfo.fromPlatform();
      final parsed = int.tryParse(info.buildNumber);
      if (parsed != null && parsed > 0 && mounted) {
        setState(() => _nativeBuildNumber = parsed);
      }
    } catch (_) {}
  }

  @override
  void dispose() {
    _reverbSub?.cancel();
    _reverb?.dispose();
    super.dispose();
  }

  Future<void> _connectUserRealtime() async {
    try {
      final storage = ref.read(sessionStorageProvider);
      final token = await storage.readAccessToken();
      if (token == null || token.isEmpty) return;

      final api = ref.read(apiClientProvider);
      const rawWsUrl = String.fromEnvironment(
        'CP_REVERB_WS_URL',
        defaultValue: 'ws://127.0.0.1:8080/app/huipper-local-key',
      );
      final client = ReverbSocketClient(
        wsUri: Uri.parse(rawWsUrl),
        channels: ['private-user.${widget.user.publicId}'],
        authorizer: (socketId, channelName) async {
          final res = await api.postJson(
            '/broadcasting/auth',
            data: {'socket_id': socketId, 'channel_name': channelName},
          );
          return res['auth']?.toString();
        },
      );
      _reverb = client;
      _reverbSub = client.events.listen(_handleRealtimeEvent);
      client.connect();
    } catch (_) {
      // Realtime WebSocket is best-effort; REST polling stays operational
    }
  }

  void _handleRealtimeEvent(ReverbEvent event) {
    if (!mounted) return;
    if (event.eventName == 'realtime.call_ringing' ||
        event.eventName == '.realtime.call_ringing') {
      final payload = (event.data['payload'] as Map<String, dynamic>?) ?? event.data;
      final callPublicId = payload['call_public_id']?.toString() ?? '';
      final callType = payload['call_type']?.toString() ?? 'audio';
      if (callPublicId.isEmpty) return;
      _showIncomingCallDialog(callPublicId, callType);
    }
  }

  Future<void> _showIncomingCallDialog(String callPublicId, String callType) async {
    final accepted = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => AlertDialog(
        title: Text('Incoming ${callType.toUpperCase()} Call'),
        content: const Text('Tap Accept to join the encrypted 1:1 call.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Decline'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Accept'),
          ),
        ],
      ),
    );
    if (!mounted) return;
    final api = ref.read(apiClientProvider);
    if (accepted == true) {
      try {
        final res = await api.postJson('/calls/$callPublicId/accept');
        final data = (res['data'] as Map<String, dynamic>?) ?? const {};
        final rtc = (data['rtc'] as Map<String, dynamic>?) ?? const {};
        if (!mounted) return;
        await Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => MobileRtcStageScreen(
              title: '1:1 ${callType.toUpperCase()} Call',
              callPublicId: callPublicId,
              credentials: RtcSessionCredentials.fromJson(rtc),
            ),
          ),
        );
      } catch (_) {}
    } else {
      try {
        await api.postJson('/calls/$callPublicId/decline');
      } catch (_) {}
    }
  }

  Future<void> _showDevicesSheet() async {
    final devicesFuture = ref.read(authControllerProvider.notifier).fetchDevices();
    if (!mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: FutureBuilder<List<ConnectedDevice>>(
            future: devicesFuture,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const SizedBox(
                  height: 160,
                  child: Center(child: CircularProgressIndicator()),
                );
              }
              if (snapshot.hasError) {
                return Text('Unable to load devices: ${snapshot.error}');
              }
              final devices = snapshot.data ?? const [];
              return Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Connected Devices',
                    style: Theme.of(context)
                        .textTheme
                        .titleMedium
                        ?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 12),
                  for (final d in devices)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.devices_outlined),
                      title: Text(d.isCurrent ? '${d.deviceName} (Current)' : d.deviceName),
                      subtitle: Text('Platform: ${d.platform}'),
                      trailing: d.isCurrent
                          ? null
                          : OutlinedButton(
                              onPressed: () async {
                                await ref
                                    .read(authControllerProvider.notifier)
                                    .revokeDevice(d.publicId);
                                if (ctx.mounted) Navigator.of(ctx).pop();
                              },
                              child: const Text('Revoke'),
                            ),
                    ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Future<void> _showDeleteAccountDialog() async {
    final passwordCtrl = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Request Account Deletion'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Deleting your account hides your profile and revokes sessions immediately. Note: App Store and Google Play subscriptions must be canceled in your store settings.',
            ),
            const SizedBox(height: 16),
            TextField(
              controller: passwordCtrl,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Current password *'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            child: const Text('Confirm Deletion'),
          ),
        ],
      ),
    );

    if (confirmed == true && passwordCtrl.text.isNotEmpty) {
      await ref.read(authControllerProvider.notifier).requestAccountDeletion(
            currentPassword: passwordCtrl.text,
          );
    }
    passwordCtrl.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isApprovedCreator = widget.user.isApprovedCreator;
    final middleLabel = isApprovedCreator ? 'Create' : 'Library';
    final middleIcon =
        isApprovedCreator ? Icons.add_box_outlined : Icons.video_library_outlined;

    final pages = <Widget>[
      FollowingFeedView(
        onRefreshBootstrap: () =>
            ref.read(bootstrapControllerProvider.notifier).refreshInForeground(),
      ),
      const DiscoverCreatorsView(),
      isApprovedCreator
          ? const CreatorComposerView()
          : const FanSubscriptionsView(),
      const MessagesAndCallsHubView(),
      _buildProfileTab(context),
    ];

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.config.branding.appName),
        actions: [
          IconButton(
            tooltip: 'Notifications',
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => const NotificationsScreen(),
              ),
            ),
            icon: const Icon(Icons.notifications_outlined),
          ),
          IconButton(
            tooltip: 'Sync dynamic branding config',
            onPressed: () =>
                ref.read(bootstrapControllerProvider.notifier).refreshInForeground(),
            icon: const Icon(Icons.sync_outlined),
          ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            if (_hasRecommendedUpdate)
              MaterialBanner(
                content: const Text('A newer version of the app is available.'),
                actions: [
                  TextButton(
                    onPressed: () async {
                      final url = !kIsWeb && Platform.isIOS
                          ? widget.config.appVersions.iosStoreUrl
                          : widget.config.appVersions.androidStoreUrl;
                      if (url != null && url.isNotEmpty) {
                        await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
                      }
                    },
                    child: const Text('Update'),
                  ),
                  TextButton(
                    onPressed: () => setState(() => _softUpdateDismissed = true),
                    child: const Text('Later'),
                  ),
                ],
              ),
            if (!widget.user.emailVerified)
              MaterialBanner(
                content: const Text('Verify your email to unlock full creator & checkout features.'),
                actions: [
                  TextButton(
                    onPressed: () =>
                        ref.read(authControllerProvider.notifier).resendVerificationEmail(),
                    child: const Text('Resend Email'),
                  ),
                ],
              ),
            Expanded(child: pages[_selectedIndex]),
          ],
        ),
      ),
      // PRD Section 03: Flutter bottom navigation: Home, Discover, Create (creators) or Library (fans), Messages, Profile
      bottomNavigationBar: NavigationBar(
        selectedIndex: _selectedIndex,
        onDestinationSelected: (idx) => setState(() => _selectedIndex = idx),
        destinations: [
          const NavigationDestination(icon: Icon(Icons.home_outlined), label: 'Home'),
          const NavigationDestination(icon: Icon(Icons.explore_outlined), label: 'Discover'),
          NavigationDestination(icon: Icon(middleIcon), label: middleLabel),
          const NavigationDestination(
            icon: Icon(Icons.chat_bubble_outline),
            label: 'Messages',
          ),
          const NavigationDestination(icon: Icon(Icons.person_outline), label: 'Profile'),
        ],
      ),
    );
  }

  Widget _buildProfileTab(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Card(
          child: ListTile(
            leading: CircleAvatar(
              backgroundColor: Theme.of(context).colorScheme.primary,
              foregroundColor: Theme.of(context).colorScheme.onPrimary,
              child: Text(
                widget.user.displayName.isNotEmpty
                    ? widget.user.displayName[0].toUpperCase()
                    : 'U',
              ),
            ),
            title: Text(widget.user.displayName),
            subtitle: Text('@${widget.user.username} • ${widget.user.accountState}'),
          ),
        ),
        const SizedBox(height: 16),
        Card(
          child: Column(
            children: [
              ListTile(
                leading: const Icon(Icons.settings_outlined),
                title: const Text('Account Settings & Data Export'),
                subtitle: const Text('Theme, notifications, push token & GDPR JSON'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const AccountSettingsScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.subscriptions_outlined),
                title: const Text('Subscriptions & Restore Purchases'),
                subtitle: const Text('Manage active renewals & store restore'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => Scaffold(
                      appBar: AppBar(title: const Text('Subscriptions')),
                      body: const FanSubscriptionsView(),
                    ),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.call_outlined),
                title: const Text('1:1 Call History'),
                subtitle: const Text('Recent audio & video calls'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const CallHistoryScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.bookmark_border),
                title: const Text('Saved Posts'),
                subtitle: const Text('Bookmarked teasers & unlocked posts'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const BookmarksScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.notifications_outlined),
                title: const Text('Notifications'),
                subtitle: const Text('Cross-device inbox & unread alerts'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const NotificationsScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.card_giftcard_outlined),
                title: const Text('Referrals'),
                subtitle: const Text('Share your code & track non-cash rewards'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const ReferralsScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.support_agent_outlined),
                title: const Text('Help & Support Tickets'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const SupportTicketsScreen(),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.gavel_outlined),
                title: const Text('Moderation Appeals'),
                subtitle: const Text('Appeal content or account decisions'),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const ModerationAppealScreen(),
                  ),
                ),
              ),
              if (widget.user.isApprovedCreator) ...[
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.tune_outlined),
                  title: const Text('Creator Studio Manager'),
                  subtitle: const Text('Payouts, plans, DM/call policies & story archive'),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => const CreatorStudioManagementScreen(),
                    ),
                  ),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.account_balance_wallet_outlined),
                  title: const Text('Creator Earnings'),
                  subtitle: const Text('Pending, available & reserve balances'),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => const CreatorEarningsScreen(),
                    ),
                  ),
                ),
              ] else ...[
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.auto_awesome_outlined),
                  title: const Text('Become a Creator'),
                  subtitle: const Text('Apply for a creator profile'),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => const CreatorApplyScreen(),
                    ),
                  ),
                ),
              ],
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.devices_outlined),
                title: const Text('Connected Devices'),
                subtitle: const Text('Inspect and revoke active sessions'),
                onTap: _showDevicesSheet,
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.policy_outlined),
                title: const Text('Terms, Privacy & Community Rules'),
                onTap: () => showModalBottomSheet<void>(
                  context: context,
                  builder: (ctx) => SafeArea(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        ListTile(
                          title: const Text('Terms of Service'),
                          onTap: () {
                            Navigator.pop(ctx);
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const CmsLegalPageScreen(
                                  slug: 'terms',
                                  title: 'Terms of Service',
                                ),
                              ),
                            );
                          },
                        ),
                        ListTile(
                          title: const Text('Privacy Notice'),
                          onTap: () {
                            Navigator.pop(ctx);
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const CmsLegalPageScreen(
                                  slug: 'privacy',
                                  title: 'Privacy Notice',
                                ),
                              ),
                            );
                          },
                        ),
                        ListTile(
                          title: const Text('Community Rules'),
                          onTap: () {
                            Navigator.pop(ctx);
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const CmsLegalPageScreen(
                                  slug: 'community-rules',
                                  title: 'Community Rules',
                                ),
                              ),
                            );
                          },
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.logout_outlined),
                title: const Text('Log out this device'),
                onTap: () => ref.read(authControllerProvider.notifier).logout(),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.phonelink_erase_outlined),
                title: const Text('Log out all devices'),
                onTap: () =>
                    ref.read(authControllerProvider.notifier).logout(allDevices: true),
              ),
              const Divider(height: 1),
              ListTile(
                leading: Icon(
                  Icons.delete_outline,
                  color: Theme.of(context).colorScheme.error,
                ),
                title: Text(
                  'Request Account Deletion',
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
                onTap: _showDeleteAccountDialog,
              ),
            ],
          ),
        ),
      ],
    );
  }
}
