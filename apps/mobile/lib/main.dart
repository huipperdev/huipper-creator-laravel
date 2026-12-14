import 'dart:io' show Platform;
import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'bootstrap/bootstrap_models.dart';
import 'bootstrap/bootstrap_service.dart';
import 'core/theme/brand_theme.dart';
import 'features/auth/auth_controller.dart';
import 'features/auth/auth_models.dart';
import 'features/entry/entry_screens.dart';
import 'features/shell/app_shell_screen.dart';

const int kCurrentAppBuildNumber = int.fromEnvironment('CP_BUILD_NUMBER', defaultValue: 1);

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const ProviderScope(child: CreatorPlatformMobileApp()));
}

class CreatorPlatformMobileApp extends ConsumerStatefulWidget {
  const CreatorPlatformMobileApp({super.key});

  @override
  ConsumerState<CreatorPlatformMobileApp> createState() =>
      _CreatorPlatformMobileAppState();
}

class _CreatorPlatformMobileAppState
    extends ConsumerState<CreatorPlatformMobileApp> with WidgetsBindingObserver {
  int _resolvedBuildNumber = kCurrentAppBuildNumber;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _loadPackageBuildNumber();
  }

  Future<void> _loadPackageBuildNumber() async {
    try {
      final info = await PackageInfo.fromPlatform();
      final parsed = int.tryParse(info.buildNumber);
      if (parsed != null && parsed > 0 && mounted) {
        setState(() => _resolvedBuildNumber = parsed);
      }
    } catch (_) {
      // Test environment or unsupported platform falls back to compile-time constant
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      // PRD Section 05: refresh dynamic branding on app foreground resume
      ref.read(bootstrapControllerProvider.notifier).refreshInForeground();
    }
  }

  bool _requiresMandatoryUpdate(BootstrapConfig config) {
    if (kIsWeb) return false;
    try {
      if (Platform.isIOS) {
        return _resolvedBuildNumber < config.appVersions.minIosBuild;
      }
      if (Platform.isAndroid) {
        return _resolvedBuildNumber < config.appVersions.minAndroidBuild;
      }
    } catch (_) {}
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final bootstrapAsync = ref.watch(bootstrapControllerProvider);
    final authState = ref.watch(authControllerProvider);
    final themeMode = ref.watch(themeModeControllerProvider);

    final activeConfig =
        bootstrapAsync.asData?.value ?? BootstrapConfig.fallbackDefault();

    final lightTheme = BrandThemeBuilder.build(
      tokens: activeConfig.branding.lightTokens,
      brightness: Brightness.light,
    );
    final darkTheme = BrandThemeBuilder.build(
      tokens: activeConfig.branding.darkTokens,
      brightness: Brightness.dark,
    );

    return MaterialApp(
      title: activeConfig.branding.appName,
      debugShowCheckedModeBanner: false,
      theme: lightTheme,
      darkTheme: darkTheme,
      themeMode: themeMode,
      home: _buildRootScreen(bootstrapAsync, activeConfig, authState),
    );
  }

  Widget _buildRootScreen(
    AsyncValue<BootstrapConfig> bootstrapAsync,
    BootstrapConfig config,
    AuthState authState,
  ) {
    if (bootstrapAsync.isLoading && !bootstrapAsync.hasValue) {
      return Scaffold(
        body: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const CircularProgressIndicator(),
              const SizedBox(height: 16),
              Text(config.branding.appName),
            ],
          ),
        ),
      );
    }

    if (config.appVersions.maintenanceMode) {
      return MaintenanceOrUpdateScreen(
        config: config,
        isMandatoryUpdate: false,
        onRetry: () =>
            ref.read(bootstrapControllerProvider.notifier).refreshInForeground(),
      );
    }

    if (_requiresMandatoryUpdate(config)) {
      return MaintenanceOrUpdateScreen(
        config: config,
        isMandatoryUpdate: true,
        onRetry: () =>
            ref.read(bootstrapControllerProvider.notifier).refreshInForeground(),
      );
    }

    if (authState.status == AuthSessionStatus.initializing) {
      return const Scaffold(
        body: Center(child: CircularProgressIndicator()),
      );
    }

    if (authState.status == AuthSessionStatus.authenticated &&
        authState.user != null) {
      return AppShellScreen(config: config, user: authState.user!);
    }

    return AuthEntryScreen(config: config);
  }
}
