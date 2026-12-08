import 'dart:async';
import 'dart:convert';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/api/api_client.dart';
import '../core/storage/secure_session_storage.dart';
import 'bootstrap_models.dart';

class BootstrapRepository {
  BootstrapRepository({required this.apiClient});

  static const _cacheJsonKey = 'cp_public_bootstrap_json';
  static const _cacheEtagKey = 'cp_public_bootstrap_etag';

  final CreatorApiClient apiClient;

  Future<BootstrapConfig> loadInitial() async {
    final cached = await readCached();
    try {
      return await fetchRemote(cached: cached);
    } catch (_) {
      return cached ?? BootstrapConfig.fallbackDefault();
    }
  }

  Future<BootstrapConfig> fetchRemote({BootstrapConfig? cached}) async {
    final currentCached = cached ?? await readCached();
    final headers = <String, String>{};
    if (currentCached?.etag != null && currentCached!.etag!.isNotEmpty) {
      headers['If-None-Match'] = currentCached.etag!;
    }

    final response = await apiClient.getJson(
      '/bootstrap',
      extraHeaders: headers.isEmpty ? null : headers,
      allowNotModified: true,
    );

    if (response.statusCode == 304 && currentCached != null) {
      return currentCached;
    }

    final body = response.data ?? const <String, dynamic>{};
    final dataMap = (body['data'] is Map<String, dynamic>)
        ? body['data'] as Map<String, dynamic>
        : body;
    final etag = response.headers.value('etag') ?? currentCached?.etag;

    final config = BootstrapConfig.fromJson(dataMap, etag: etag);
    await persistCache(config);
    return config;
  }

  Future<BootstrapConfig?> readCached() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_cacheJsonKey);
    if (raw == null || raw.isEmpty) return null;
    try {
      final decoded = jsonDecode(raw) as Map<String, dynamic>;
      final etag = prefs.getString(_cacheEtagKey);
      return BootstrapConfig.fromJson(decoded, etag: etag);
    } catch (_) {
      return null;
    }
  }

  Future<void> persistCache(BootstrapConfig config) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_cacheJsonKey, jsonEncode(config.toJson()));
    if (config.etag != null) {
      await prefs.setString(_cacheEtagKey, config.etag!);
    }
  }
}

final originConfigProvider = Provider<TrustedOriginConfig>(
  (ref) => TrustedOriginConfig.fromEnvironment(),
);

final sessionStorageProvider = Provider<SessionStorage>(
  (ref) => PlatformSecureSessionStorage(),
);

final apiClientProvider = Provider<CreatorApiClient>(
  (ref) => CreatorApiClient(
    originConfig: ref.watch(originConfigProvider),
    sessionStorage: ref.watch(sessionStorageProvider),
  ),
);

final bootstrapRepositoryProvider = Provider<BootstrapRepository>(
  (ref) => BootstrapRepository(apiClient: ref.watch(apiClientProvider)),
);

class BootstrapController extends AsyncNotifier<BootstrapConfig> {
  Timer? _foregroundTimer;

  @override
  Future<BootstrapConfig> build() async {
    final repo = ref.watch(bootstrapRepositoryProvider);
    _startForegroundPolling();
    ref.onDispose(() {
      _foregroundTimer?.cancel();
      _foregroundTimer = null;
    });
    return repo.loadInitial();
  }

  void _startForegroundPolling() {
    _foregroundTimer?.cancel();
    // PRD Section 05: refresh at least every 60 foreground seconds using conditional requests
    _foregroundTimer = Timer.periodic(const Duration(seconds: 60), (_) {
      refreshInForeground();
    });
  }

  Future<void> refreshInForeground() async {
    final repo = ref.read(bootstrapRepositoryProvider);
    final current = state.asData?.value;
    try {
      final updated = await repo.fetchRemote(cached: current);
      if (current == null || updated.configVersion != current.configVersion) {
        state = AsyncData(updated);
      }
    } catch (_) {
      // Keep last-known-good configuration when offline
    }
  }
}

final bootstrapControllerProvider =
    AsyncNotifierProvider<BootstrapController, BootstrapConfig>(
  BootstrapController.new,
);
