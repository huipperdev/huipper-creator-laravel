import 'dart:convert';
import 'dart:io' show Platform;
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../auth/auth_controller.dart';

/// PRD Section 06: Complete Password Reset with emailed token (`POST /api/v1/auth/reset-password`).
class ResetPasswordScreen extends ConsumerStatefulWidget {
  const ResetPasswordScreen({super.key, this.initialEmail = ''});

  final String initialEmail;

  @override
  ConsumerState<ResetPasswordScreen> createState() => _ResetPasswordScreenState();
}

class _ResetPasswordScreenState extends ConsumerState<ResetPasswordScreen> {
  late final TextEditingController _emailCtrl;
  final _tokenCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _emailCtrl = TextEditingController(text: widget.initialEmail);
  }

  @override
  void dispose() {
    _emailCtrl.dispose();
    _tokenCtrl.dispose();
    _passwordCtrl.dispose();
    _confirmCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final ok = await ref.read(authControllerProvider.notifier).resetPassword(
          email: _emailCtrl.text,
          token: _tokenCtrl.text,
          password: _passwordCtrl.text,
          passwordConfirmation: _confirmCtrl.text,
        );
    if (ok && mounted) {
      Navigator.of(context).pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Reset Password')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (auth.errorMessage != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Text(
                auth.errorMessage!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ),
          TextField(
            controller: _emailCtrl,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(labelText: 'Account Email'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _tokenCtrl,
            decoration: const InputDecoration(labelText: 'Reset Token from Email'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _passwordCtrl,
            obscureText: true,
            decoration: const InputDecoration(
              labelText: 'New Password (10+ chars, mixed case + number)',
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _confirmCtrl,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Confirm New Password'),
          ),
          const SizedBox(height: 20),
          FilledButton(
            onPressed: auth.isSubmitting ? null : _submit,
            child: auth.isSubmitting
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Text('Reset Password & Revoke Old Sessions'),
          ),
        ],
      ),
    );
  }
}

/// PRD Sections 06 & 19: Mobile Settings (`GET/PATCH /api/v1/settings`), Push Token Registration
/// (`POST /api/v1/devices/push-token`), and GDPR Personal Data Export (`GET /api/v1/account/export`).
class AccountSettingsScreen extends ConsumerStatefulWidget {
  const AccountSettingsScreen({super.key});

  @override
  ConsumerState<AccountSettingsScreen> createState() =>
      _AccountSettingsScreenState();
}

class _AccountSettingsScreenState extends ConsumerState<AccountSettingsScreen> {
  final _displayNameCtrl = TextEditingController();
  final _pushTokenCtrl = TextEditingController();
  final _curPasswordCtrl = TextEditingController();
  final _newPasswordCtrl = TextEditingController();
  final _confirmNewPasswordCtrl = TextEditingController();
  final _emailPasswordCtrl = TextEditingController();
  final _newEmailCtrl = TextEditingController();
  List<Map<String, dynamic>> _blockedUsers = const [];
  List<Map<String, dynamic>> _mutedUsers = const [];
  String _themePref = 'system';
  bool _notifyMessages = true;
  bool _notifyLiveCalls = true;
  bool _notifyCommerce = true;
  bool _notifyMarketing = false;
  bool _loading = true;
  bool _saving = false;
  String? _statusMessage;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _displayNameCtrl.dispose();
    _pushTokenCtrl.dispose();
    _curPasswordCtrl.dispose();
    _newPasswordCtrl.dispose();
    _confirmNewPasswordCtrl.dispose();
    _emailPasswordCtrl.dispose();
    _newEmailCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final api = ref.read(apiClientProvider);
      final res = await api.getJson('/settings');
      final safetyRes = await api.getJson('/account/safety');
      final data = (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      final safety = (safetyRes.data?['data'] as Map<String, dynamic>?) ?? const {};
      final prefs =
          (data['notification_preferences'] as Map<String, dynamic>?) ?? const {};
      setState(() {
        _displayNameCtrl.text = data['display_name']?.toString() ?? '';
        _themePref = data['theme_preference']?.toString() ?? 'system';
        _notifyMessages = (prefs['messages_push'] ?? prefs['messages']) != false;
        _notifyLiveCalls = (prefs['social_push'] ?? prefs['live_and_calls']) != false;
        _notifyCommerce = (prefs['commerce_email'] ?? prefs['commerce']) != false;
        _notifyMarketing = prefs['marketing_email'] == true;
        _blockedUsers = ((safety['blocked_users'] as List?) ?? const [])
            .whereType<Map<String, dynamic>>()
            .toList();
        _mutedUsers = ((safety['muted_users'] as List?) ?? const [])
            .whereType<Map<String, dynamic>>()
            .toList();
        _loading = false;
      });
      ref
          .read(themeModeControllerProvider.notifier)
          .setFromPreference(_themePref);
    } catch (e) {
      setState(() {
        _loading = false;
        _statusMessage = 'Unable to load settings: $e';
      });
    }
  }

  Future<void> _changePassword() async {
    try {
      await ref.read(apiClientProvider).postJson(
        '/settings/password',
        data: {
          'current_password': _curPasswordCtrl.text,
          'password': _newPasswordCtrl.text,
          'password_confirmation': _confirmNewPasswordCtrl.text,
        },
      );
      _curPasswordCtrl.clear();
      _newPasswordCtrl.clear();
      _confirmNewPasswordCtrl.clear();
      setState(() => _statusMessage = 'Password updated and other sessions revoked.');
    } catch (e) {
      setState(() => _statusMessage = 'Password change failed: $e');
    }
  }

  Future<void> _requestEmailChange() async {
    try {
      await ref.read(apiClientProvider).postJson(
        '/settings/email',
        data: {
          'current_password': _emailPasswordCtrl.text,
          'new_email': _newEmailCtrl.text.trim(),
        },
      );
      _emailPasswordCtrl.clear();
      _newEmailCtrl.clear();
      setState(() => _statusMessage = 'Email confirmation link sent to new address.');
    } catch (e) {
      setState(() => _statusMessage = 'Email change failed: $e');
    }
  }

  Future<void> _unblock(String publicId) async {
    await ref.read(apiClientProvider).deleteJson('/users/$publicId/block');
    await _load();
  }

  Future<void> _unmute(String publicId) async {
    await ref.read(apiClientProvider).deleteJson('/users/$publicId/mute');
    await _load();
  }

  Future<void> _saveSettings() async {
    setState(() {
      _saving = true;
      _statusMessage = null;
    });
    try {
      await ref.read(apiClientProvider).patchJson(
        '/settings',
        data: {
          'display_name': _displayNameCtrl.text.trim(),
          'theme_preference': _themePref,
          'notification_preferences': {
            'messages_push': _notifyMessages,
            'social_push': _notifyLiveCalls,
            'commerce_email': _notifyCommerce,
            'marketing_email': _notifyMarketing,
          },
        },
      );
      ref
          .read(themeModeControllerProvider.notifier)
          .setFromPreference(_themePref);
      setState(() {
        _saving = false;
        _statusMessage = 'Settings saved and synced.';
      });
    } catch (e) {
      setState(() {
        _saving = false;
        _statusMessage = 'Failed to save settings: $e';
      });
    }
  }

  Future<void> _registerPushToken() async {
    final token = _pushTokenCtrl.text.trim();
    if (token.isEmpty) return;
    final platform = !kIsWeb && Platform.isIOS ? 'ios' : 'android';
    try {
      await ref.read(apiClientProvider).postJson(
        '/devices/push-token',
        data: {'push_token': token, 'platform': platform},
      );
      setState(() => _statusMessage = 'Push notification token registered.');
    } catch (e) {
      setState(() => _statusMessage = 'Push registration error: $e');
    }
  }

  Future<void> _exportPersonalData() async {
    try {
      final res = await ref.read(apiClientProvider).getJson('/account/export');
      final pretty = const JsonEncoder.withIndent('  ')
          .convert(res.data?['data'] ?? const {});
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Personal Data Export (JSON)'),
          content: SizedBox(
            width: double.maxFinite,
            height: 320,
            child: SingleChildScrollView(
              child: SelectableText(
                pretty,
                style: const TextStyle(fontFamily: 'monospace', fontSize: 11),
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () async {
                await Clipboard.setData(ClipboardData(text: pretty));
                if (ctx.mounted) Navigator.pop(ctx);
              },
              child: const Text('Copy JSON'),
            ),
            TextButton(
              onPressed: () => Navigator.pop(ctx),
              child: const Text('Close'),
            ),
          ],
        ),
      );
    } catch (e) {
      setState(() => _statusMessage = 'Data export error: $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Account Settings')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_statusMessage != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Text(_statusMessage!),
                      ),
                    ),
                  ),
                TextField(
                  controller: _displayNameCtrl,
                  decoration: const InputDecoration(labelText: 'Display Name'),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _themePref,
                  decoration: const InputDecoration(labelText: 'App Theme'),
                  items: const [
                    DropdownMenuItem(value: 'system', child: Text('System Default')),
                    DropdownMenuItem(value: 'light', child: Text('Light Mode')),
                    DropdownMenuItem(value: 'dark', child: Text('Dark Mode')),
                  ],
                  onChanged: (v) {
                    if (v != null) setState(() => _themePref = v);
                  },
                ),
                const SizedBox(height: 16),
                Text(
                  'Notification Preferences',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                SwitchListTile(
                  value: _notifyMessages,
                  onChanged: (v) => setState(() => _notifyMessages = v),
                  title: const Text('Direct Messages'),
                ),
                SwitchListTile(
                  value: _notifyLiveCalls,
                  onChanged: (v) => setState(() => _notifyLiveCalls = v),
                  title: const Text('Live Streams & 1:1 Calls'),
                ),
                SwitchListTile(
                  value: _notifyCommerce,
                  onChanged: (v) => setState(() => _notifyCommerce = v),
                  title: const Text('Purchases, Renewals & Payouts'),
                ),
                SwitchListTile(
                  value: _notifyMarketing,
                  onChanged: (v) => setState(() => _notifyMarketing = v),
                  title: const Text('Product Updates & Promotions'),
                ),
                const SizedBox(height: 12),
                FilledButton(
                  onPressed: _saving ? null : _saveSettings,
                  child: const Text('Save Account Settings'),
                ),
                const Divider(height: 32),
                Text(
                  'Push Notifications (FCM / APNs)',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                TextField(
                  controller: _pushTokenCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Device Push Token',
                    hintText: 'Paste FCM/APNs registration token',
                  ),
                ),
                const SizedBox(height: 8),
                OutlinedButton(
                  onPressed: _registerPushToken,
                  child: const Text('Register Device Push Token'),
                ),
                const Divider(height: 32),
                Text(
                  'Privacy & Data Portability',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: _exportPersonalData,
                  icon: const Icon(Icons.download_outlined),
                  label: const Text('Export My Personal Data (JSON)'),
                ),
                const Divider(height: 32),
                Text(
                  'Change Password',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                TextField(
                  controller: _curPasswordCtrl,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'Current Password'),
                ),
                TextField(
                  controller: _newPasswordCtrl,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'New Password (10+ chars)'),
                ),
                TextField(
                  controller: _confirmNewPasswordCtrl,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'Confirm New Password'),
                ),
                const SizedBox(height: 8),
                OutlinedButton(
                  onPressed: _changePassword,
                  child: const Text('Update Password'),
                ),
                const Divider(height: 32),
                Text(
                  'Change Email Address',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                TextField(
                  controller: _emailPasswordCtrl,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'Current Password'),
                ),
                TextField(
                  controller: _newEmailCtrl,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(labelText: 'New Email Address'),
                ),
                const SizedBox(height: 8),
                OutlinedButton(
                  onPressed: _requestEmailChange,
                  child: const Text('Send Email Change Confirmation'),
                ),
                const Divider(height: 32),
                Text(
                  'Blocked (${_blockedUsers.length}) & Muted (${_mutedUsers.length}) Accounts',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                for (final b in _blockedUsers)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text('@${b['username']}'),
                    subtitle: const Text('Blocked'),
                    trailing: TextButton(
                      onPressed: () => _unblock(b['public_id'].toString()),
                      child: const Text('Unblock'),
                    ),
                  ),
                for (final m in _mutedUsers)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text('@${m['username']}'),
                    subtitle: const Text('Muted'),
                    trailing: TextButton(
                      onPressed: () => _unmute(m['public_id'].toString()),
                      child: const Text('Unmute'),
                    ),
                  ),
              ],
            ),
    );
  }
}

/// PRD Section 20: Versioned CMS Policy Viewer (`GET /api/v1/cms/{slug}`).
class CmsLegalPageScreen extends ConsumerStatefulWidget {
  const CmsLegalPageScreen({
    super.key,
    required this.slug,
    required this.title,
  });

  final String slug;
  final String title;

  @override
  ConsumerState<CmsLegalPageScreen> createState() => _CmsLegalPageScreenState();
}

class _CmsLegalPageScreenState extends ConsumerState<CmsLegalPageScreen> {
  String _body = '';
  int _version = 1;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res =
          await ref.read(apiClientProvider).getJson('/cms/${widget.slug}');
      final data = (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      setState(() {
        _body = data['body_markdown']?.toString() ??
            data['body']?.toString() ??
            'No published policy text found.';
        _version = (data['version'] as num?)?.toInt() ?? 1;
        _loading = false;
      });
    } catch (e) {
      setState(() {
        _loading = false;
        _error = 'Unable to load legal document: $e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('${widget.title} (v$_version)')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Padding(padding: const EdgeInsets.all(20), child: Text(_error!)))
              : SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: SelectableText(_body),
                ),
    );
  }
}

/// PRD Section 11: Submit Moderation Appeal (`POST /api/v1/moderation/appeals`).
class ModerationAppealScreen extends ConsumerStatefulWidget {
  const ModerationAppealScreen({super.key});

  @override
  ConsumerState<ModerationAppealScreen> createState() =>
      _ModerationAppealScreenState();
}

class _ModerationAppealScreenState
    extends ConsumerState<ModerationAppealScreen> {
  final _actionIdCtrl = TextEditingController();
  final _statementCtrl = TextEditingController();
  bool _submitting = false;
  String? _feedback;

  @override
  void dispose() {
    _actionIdCtrl.dispose();
    _statementCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_actionIdCtrl.text.trim().isEmpty || _statementCtrl.text.trim().length < 10) {
      setState(() => _feedback = 'Enter a moderation action ID and at least 10 characters.');
      return;
    }
    setState(() {
      _submitting = true;
      _feedback = null;
    });
    try {
      await ref.read(apiClientProvider).postJson(
        '/moderation/appeals',
        data: {
          'moderation_action_public_id': _actionIdCtrl.text.trim(),
          'appeal_statement': _statementCtrl.text.trim(),
        },
      );
      setState(() {
        _submitting = false;
        _feedback = 'Appeal submitted for independent moderator review.';
      });
      _actionIdCtrl.clear();
      _statementCtrl.clear();
    } catch (e) {
      setState(() {
        _submitting = false;
        _feedback = 'Appeal submission failed: $e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Moderation Appeals')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_feedback != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Text(_feedback!),
                ),
              ),
            ),
          TextField(
            controller: _actionIdCtrl,
            decoration: const InputDecoration(
              labelText: 'Moderation Action Public ID (26-char ULID)',
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _statementCtrl,
            maxLines: 4,
            decoration: const InputDecoration(
              labelText: 'Appeal Statement (explain why action should be overturned)',
            ),
          ),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _submitting ? null : _submit,
            child: const Text('Submit Moderation Appeal'),
          ),
        ],
      ),
    );
  }
}

/// Reusable PRD Section 11 Report Dialog supporting post, comment, story, user, message, live_session.
Future<void> showReportTargetDialog({
  required BuildContext context,
  required WidgetRef ref,
  required String targetType,
  required String targetPublicId,
}) async {
  String reasonCode = 'policy_violation';
  final detailsCtrl = TextEditingController();

  final submitted = await showDialog<bool>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setDialogState) => AlertDialog(
        title: Text('Report ${targetType.replaceAll('_', ' ')}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            DropdownButtonFormField<String>(
              initialValue: reasonCode,
              decoration: const InputDecoration(labelText: 'Reason'),
              items: const [
                DropdownMenuItem(value: 'policy_violation', child: Text('Policy Violation')),
                DropdownMenuItem(value: 'harassment', child: Text('Harassment / Abuse')),
                DropdownMenuItem(value: 'spam', child: Text('Spam / Scam')),
                DropdownMenuItem(value: 'copyright', child: Text('Copyright / Impersonation')),
              ],
              onChanged: (v) {
                if (v != null) setDialogState(() => reasonCode = v);
              },
            ),
            const SizedBox(height: 12),
            TextField(
              controller: detailsCtrl,
              maxLines: 2,
              decoration: const InputDecoration(labelText: 'Details (optional)'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Submit Report'),
          ),
        ],
      ),
    ),
  );

  if (submitted == true) {
    try {
      await ref.read(apiClientProvider).postJson(
        '/reports',
        data: {
          'target_type': targetType,
          'target_public_id': targetPublicId,
          'reason_code': reasonCode,
          if (detailsCtrl.text.trim().isNotEmpty) 'details': detailsCtrl.text.trim(),
        },
      );
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Report submitted for moderation review.')),
        );
      }
    } catch (e) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not submit report: $e')),
        );
      }
    }
  }
  detailsCtrl.dispose();
}
