import 'dart:io' show Platform;
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../bootstrap/bootstrap_models.dart';
import '../account/account_settings_and_legal_screens.dart';
import '../auth/auth_controller.dart';

class MaintenanceOrUpdateScreen extends StatelessWidget {
  const MaintenanceOrUpdateScreen({
    super.key,
    required this.config,
    required this.isMandatoryUpdate,
    required this.onRetry,
  });

  final BootstrapConfig config;
  final bool isMandatoryUpdate;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final title = isMandatoryUpdate
        ? 'Update Required'
        : '${config.branding.appName} Under Maintenance';
    final description = isMandatoryUpdate
        ? 'A newer app version is required to continue safely. Your account and existing purchases remain intact.'
        : (config.appVersions.maintenanceMessage ??
            'Scheduled maintenance is in progress. Please check back shortly.');

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 420),
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Icon(
                        isMandatoryUpdate ? Icons.system_update_outlined : Icons.build_outlined,
                        size: 40,
                        color: Theme.of(context).colorScheme.primary,
                      ),
                      const SizedBox(height: 16),
                      Text(
                        title,
                        style: Theme.of(context)
                            .textTheme
                            .titleLarge
                            ?.copyWith(fontWeight: FontWeight.bold),
                        textAlign: TextAlign.center,
                      ),
                      const SizedBox(height: 8),
                      Text(
                        description,
                        style: Theme.of(context).textTheme.bodyMedium,
                        textAlign: TextAlign.center,
                      ),
                      const SizedBox(height: 16),
                      Text(
                        'Support contact: ${config.branding.supportEmail}',
                        style: Theme.of(context).textTheme.bodySmall,
                        textAlign: TextAlign.center,
                      ),
                      const SizedBox(height: 20),
                      if (isMandatoryUpdate) ...[
                        FilledButton.icon(
                          onPressed: () async {
                            final url = !kIsWeb && Platform.isIOS
                                ? config.appVersions.iosStoreUrl
                                : config.appVersions.androidStoreUrl;
                            if (url != null && url.isNotEmpty) {
                              await launchUrl(
                                Uri.parse(url),
                                mode: LaunchMode.externalApplication,
                              );
                            }
                          },
                          icon: const Icon(Icons.open_in_new),
                          label: const Text('Update Now in Store'),
                        ),
                        const SizedBox(height: 10),
                      ],
                      OutlinedButton(
                        onPressed: onRetry,
                        child: Text(isMandatoryUpdate ? 'Check Status Again' : 'Retry Connection'),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

enum _AuthMode { login, register, forgot }

class AuthEntryScreen extends ConsumerStatefulWidget {
  const AuthEntryScreen({super.key, required this.config});

  final BootstrapConfig config;

  @override
  ConsumerState<AuthEntryScreen> createState() => _AuthEntryScreenState();
}

class _AuthEntryScreenState extends ConsumerState<AuthEntryScreen> {
  _AuthMode _mode = _AuthMode.login;

  final _displayNameCtrl = TextEditingController();
  final _usernameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _confirmPasswordCtrl = TextEditingController();
  final _mfaCodeCtrl = TextEditingController();
  final _referralCtrl = TextEditingController();

  bool _ageConfirmed = false;
  bool _termsAccepted = false;
  bool _marketingOptIn = false;

  @override
  void dispose() {
    _displayNameCtrl.dispose();
    _usernameCtrl.dispose();
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _confirmPasswordCtrl.dispose();
    _mfaCodeCtrl.dispose();
    _referralCtrl.dispose();
    super.dispose();
  }

  String _detectPlatform() {
    if (kIsWeb) return 'other';
    try {
      if (Platform.isIOS) return 'ios';
      if (Platform.isAndroid) return 'android';
    } catch (_) {}
    return 'other';
  }

  String? _fieldError(Map<String, List<String>> errors, String key) {
    final items = errors[key];
    return (items != null && items.isNotEmpty) ? items.first : null;
  }

  Future<void> _submit() async {
    final notifier = ref.read(authControllerProvider.notifier);
    final platform = _detectPlatform();

    if (_mode == _AuthMode.login) {
      await notifier.login(
        email: _emailCtrl.text,
        password: _passwordCtrl.text,
        deviceName: 'Flutter ${platform.toUpperCase()} App',
        platform: platform,
        mfaCode: _mfaCodeCtrl.text,
      );
    } else if (_mode == _AuthMode.register) {
      await notifier.register(
        displayName: _displayNameCtrl.text,
        username: _usernameCtrl.text,
        email: _emailCtrl.text,
        password: _passwordCtrl.text,
        passwordConfirmation: _confirmPasswordCtrl.text,
        ageConfirmed: _ageConfirmed,
        termsAccepted: _termsAccepted,
        marketingOptIn: _marketingOptIn,
        deviceName: 'Flutter ${platform.toUpperCase()} App',
        platform: platform,
        referralCode: _referralCtrl.text,
      );
    } else {
      await notifier.requestPasswordReset(_emailCtrl.text);
    }
  }

  @override
  Widget build(BuildContext context) {
    final authState = ref.watch(authControllerProvider);
    final brand = widget.config.branding;

    return Scaffold(
      appBar: AppBar(
        title: Text(brand.appName),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 16),
            child: Center(
              child: Text(
                'v${widget.config.configVersion}',
                style: Theme.of(context).textTheme.labelMedium,
              ),
            ),
          ),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Card(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        _mode == _AuthMode.login
                            ? 'Sign in to ${brand.appName}'
                            : _mode == _AuthMode.register
                                ? 'Create your Fan account'
                                : 'Reset your password',
                        style: Theme.of(context)
                            .textTheme
                            .headlineSmall
                            ?.copyWith(fontWeight: FontWeight.bold),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        _mode == _AuthMode.register
                            ? 'Default role is Fan. Creator publishing applications are submitted from your profile after verification.'
                            : 'Fan & Creator mobile workspace.',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                      const SizedBox(height: 16),
                      if (authState.errorMessage != null) ...[
                        Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: Theme.of(context).colorScheme.error),
                          ),
                          child: Text(
                            authState.errorMessage!,
                            style: TextStyle(color: Theme.of(context).colorScheme.error),
                          ),
                        ),
                        const SizedBox(height: 16),
                      ],
                      if (authState.infoMessage != null) ...[
                        Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: Theme.of(context).colorScheme.primary),
                          ),
                          child: Text(authState.infoMessage!),
                        ),
                        const SizedBox(height: 16),
                      ],
                      if (_mode == _AuthMode.register) ...[
                        TextField(
                          controller: _displayNameCtrl,
                          decoration: InputDecoration(
                            labelText: 'Display name *',
                            errorText: _fieldError(authState.fieldErrors, 'display_name'),
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _usernameCtrl,
                          decoration: InputDecoration(
                            labelText: 'Username *',
                            helperText: 'Letters, numbers, and underscores',
                            errorText: _fieldError(authState.fieldErrors, 'username'),
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
                      TextField(
                        controller: _emailCtrl,
                        keyboardType: TextInputType.emailAddress,
                        decoration: InputDecoration(
                          labelText: 'Email address *',
                          errorText: _fieldError(authState.fieldErrors, 'email'),
                        ),
                      ),
                      if (_mode != _AuthMode.forgot) ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: _passwordCtrl,
                          obscureText: true,
                          decoration: InputDecoration(
                            labelText: 'Password *',
                            errorText: _fieldError(authState.fieldErrors, 'password'),
                          ),
                        ),
                      ],
                      if (_mode == _AuthMode.login) ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: _mfaCodeCtrl,
                          keyboardType: TextInputType.number,
                          decoration: InputDecoration(
                            labelText: 'Authenticator / recovery code (if enabled)',
                            errorText: _fieldError(authState.fieldErrors, 'mfa_code'),
                          ),
                        ),
                      ],
                      if (_mode == _AuthMode.register) ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: _confirmPasswordCtrl,
                          obscureText: true,
                          decoration: const InputDecoration(
                            labelText: 'Confirm password *',
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _referralCtrl,
                          decoration: const InputDecoration(
                            labelText: 'Referral code (optional)',
                          ),
                        ),
                        const SizedBox(height: 12),
                        CheckboxListTile(
                          contentPadding: EdgeInsets.zero,
                          value: _ageConfirmed,
                          onChanged: (v) => setState(() => _ageConfirmed = v == true),
                          title: const Text(
                            'I confirm that I am 18+ years old.',
                            style: TextStyle(fontSize: 14),
                          ),
                          subtitle: (authState.fieldErrors['age_confirmed']?.isNotEmpty ?? false)
                              ? Text(
                                  authState.fieldErrors['age_confirmed']!.join(' '),
                                  style: TextStyle(
                                    color: Theme.of(context).colorScheme.error,
                                    fontSize: 12,
                                  ),
                                )
                              : null,
                        ),
                        CheckboxListTile(
                          contentPadding: EdgeInsets.zero,
                          value: _termsAccepted,
                          onChanged: (v) => setState(() => _termsAccepted = v == true),
                          subtitle: (authState.fieldErrors['terms_accepted']?.isNotEmpty ?? false)
                              ? Text(
                                  authState.fieldErrors['terms_accepted']!.join(' '),
                                  style: TextStyle(
                                    color: Theme.of(context).colorScheme.error,
                                    fontSize: 12,
                                  ),
                                )
                              : null,
                          title: Wrap(
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              const Text('I accept the ', style: TextStyle(fontSize: 14)),
                              InkWell(
                                onTap: () => Navigator.of(context).push(
                                  MaterialPageRoute<void>(
                                    builder: (_) => const CmsLegalPageScreen(
                                      slug: 'terms',
                                      title: 'Terms of Service',
                                    ),
                                  ),
                                ),
                                child: Text(
                                  'Terms of Service',
                                  style: TextStyle(
                                    fontSize: 14,
                                    color: Theme.of(context).colorScheme.primary,
                                    decoration: TextDecoration.underline,
                                  ),
                                ),
                              ),
                              const Text(' and ', style: TextStyle(fontSize: 14)),
                              InkWell(
                                onTap: () => Navigator.of(context).push(
                                  MaterialPageRoute<void>(
                                    builder: (_) => const CmsLegalPageScreen(
                                      slug: 'privacy',
                                      title: 'Privacy Notice',
                                    ),
                                  ),
                                ),
                                child: Text(
                                  'Privacy Notice',
                                  style: TextStyle(
                                    fontSize: 14,
                                    color: Theme.of(context).colorScheme.primary,
                                    decoration: TextDecoration.underline,
                                  ),
                                ),
                              ),
                              const Text('.', style: TextStyle(fontSize: 14)),
                            ],
                          ),
                        ),
                        CheckboxListTile(
                          contentPadding: EdgeInsets.zero,
                          value: _marketingOptIn,
                          onChanged: (v) => setState(() => _marketingOptIn = v == true),
                          title: const Text(
                            'Optional: Receive product updates.',
                            style: TextStyle(fontSize: 13),
                          ),
                        ),
                      ],
                      const SizedBox(height: 16),
                      FilledButton(
                        onPressed: authState.isSubmitting ? null : _submit,
                        child: authState.isSubmitting
                            ? const SizedBox(
                                height: 20,
                                width: 20,
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : Text(
                                _mode == _AuthMode.login
                                    ? 'Sign In'
                                    : _mode == _AuthMode.register
                                        ? 'Create Account'
                                        : 'Send Recovery Link',
                              ),
                      ),
                      const SizedBox(height: 12),
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        children: [
                          if (_mode != _AuthMode.login)
                            TextButton(
                              onPressed: () => setState(() => _mode = _AuthMode.login),
                              child: const Text('Back to Sign In'),
                            ),
                          if (_mode == _AuthMode.login)
                            TextButton(
                              onPressed: () => setState(() => _mode = _AuthMode.register),
                              child: const Text('Create account'),
                            ),
                          if (_mode == _AuthMode.login)
                            TextButton(
                              onPressed: () => setState(() => _mode = _AuthMode.forgot),
                              child: const Text('Forgot password?'),
                            ),
                          if (_mode == _AuthMode.forgot)
                            TextButton(
                              onPressed: () => Navigator.of(context).push(
                                MaterialPageRoute<void>(
                                  builder: (_) => ResetPasswordScreen(
                                    initialEmail: _emailCtrl.text.trim(),
                                  ),
                                ),
                              ),
                              child: const Text('Have a reset token?'),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
