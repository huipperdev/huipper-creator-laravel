import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'auth_models.dart';

class AuthController extends Notifier<AuthState> {
  @override
  AuthState build() {
    Future.microtask(hydrateSession);
    return const AuthState(status: AuthSessionStatus.initializing);
  }

  Future<void> hydrateSession() async {
    final storage = ref.read(sessionStorageProvider);
    final token = await storage.readAccessToken();
    if (token == null || token.isEmpty) {
      state = const AuthState(status: AuthSessionStatus.unauthenticated);
      return;
    }

    try {
      final api = ref.read(apiClientProvider);
      final response = await api.getJson('/me');
      final body = response.data ?? const <String, dynamic>{};
      final userMap = (body['data'] is Map<String, dynamic>)
          ? body['data'] as Map<String, dynamic>
          : body;
      state = AuthState(
        status: AuthSessionStatus.authenticated,
        user: AuthenticatedUser.fromJson(userMap),
      );
    } on ApiClientException catch (e) {
      if (e.statusCode == 401 || e.statusCode == 403) {
        await storage.clearSensitiveSessionAndCaches();
        state = const AuthState(status: AuthSessionStatus.unauthenticated);
      } else {
        state = AuthState(
          status: AuthSessionStatus.unauthenticated,
          errorMessage: e.message,
        );
      }
    }
  }

  Future<bool> login({
    required String email,
    required String password,
    required String deviceName,
    required String platform,
    String? mfaCode,
  }) async {
    if (state.isSubmitting) return false;
    state = state.copyWith(
      isSubmitting: true,
      clearError: true,
      clearInfo: true,
      fieldErrors: const {},
    );

    try {
      final api = ref.read(apiClientProvider);
      final storage = ref.read(sessionStorageProvider);
      final payload = await api.postJson(
        '/auth/login',
        data: {
          'email': email.trim(),
          'password': password,
          'device_name': deviceName,
          'platform': platform,
          if (mfaCode != null && mfaCode.trim().isNotEmpty)
            'mfa_code': mfaCode.trim(),
        },
      );
      final data = (payload['data'] as Map<String, dynamic>?) ?? payload;
      final token = data['access_token']?.toString() ?? '';
      final devicePublicId = data['device_public_id']?.toString() ?? '';
      final userJson = (data['user'] as Map<String, dynamic>?) ?? const {};

      await storage.writeAccessToken(token);
      if (devicePublicId.isNotEmpty) {
        await storage.writeDevicePublicId(devicePublicId);
      }

      state = AuthState(
        status: AuthSessionStatus.authenticated,
        user: AuthenticatedUser.fromJson(userJson),
      );
      return true;
    } on ApiClientException catch (e) {
      state = state.copyWith(
        isSubmitting: false,
        errorMessage: e.message,
        fieldErrors: e.fieldErrors,
      );
      return false;
    }
  }

  Future<bool> register({
    required String displayName,
    required String username,
    required String email,
    required String password,
    required String passwordConfirmation,
    required bool ageConfirmed,
    required bool termsAccepted,
    required bool marketingOptIn,
    required String deviceName,
    required String platform,
    String? referralCode,
  }) async {
    if (state.isSubmitting) return false;
    state = state.copyWith(
      isSubmitting: true,
      clearError: true,
      clearInfo: true,
      fieldErrors: const {},
    );

    try {
      final api = ref.read(apiClientProvider);
      final storage = ref.read(sessionStorageProvider);
      final payload = await api.postJson(
        '/auth/register',
        data: {
          'display_name': displayName.trim(),
          'username': username.trim(),
          'email': email.trim(),
          'password': password,
          'password_confirmation': passwordConfirmation,
          'age_confirmed': ageConfirmed,
          'terms_accepted': termsAccepted,
          'marketing_opt_in': marketingOptIn,
          'device_name': deviceName,
          'platform': platform,
          if (referralCode != null && referralCode.trim().isNotEmpty)
            'referral_code': referralCode.trim(),
        },
      );

      final data = (payload['data'] as Map<String, dynamic>?) ?? payload;
      final token = data['access_token']?.toString() ?? '';
      final devicePublicId = data['device_public_id']?.toString() ?? '';
      final userJson = (data['user'] as Map<String, dynamic>?) ?? const {};

      await storage.writeAccessToken(token);
      if (devicePublicId.isNotEmpty) {
        await storage.writeDevicePublicId(devicePublicId);
      }

      state = AuthState(
        status: AuthSessionStatus.authenticated,
        user: AuthenticatedUser.fromJson(userJson),
        infoMessage: 'Welcome! Verify your email to unlock full account actions.',
      );
      return true;
    } on ApiClientException catch (e) {
      state = state.copyWith(
        isSubmitting: false,
        errorMessage: e.message,
        fieldErrors: e.fieldErrors,
      );
      return false;
    }
  }

  Future<void> requestPasswordReset(String email) async {
    if (state.isSubmitting) return;
    state = state.copyWith(isSubmitting: true, clearError: true, clearInfo: true);
    try {
      final api = ref.read(apiClientProvider);
      await api.postJson('/auth/forgot-password', data: {'email': email.trim()});
      state = state.copyWith(
        isSubmitting: false,
        infoMessage:
            'If an account matches that email, a password reset link/token has been sent.',
      );
    } on ApiClientException catch (e) {
      state = state.copyWith(isSubmitting: false, errorMessage: e.message);
    }
  }

  Future<bool> resetPassword({
    required String email,
    required String token,
    required String password,
    required String passwordConfirmation,
  }) async {
    if (state.isSubmitting) return false;
    state = state.copyWith(isSubmitting: true, clearError: true, clearInfo: true);
    try {
      final api = ref.read(apiClientProvider);
      await api.postJson(
        '/auth/reset-password',
        data: {
          'email': email.trim(),
          'token': token.trim(),
          'password': password,
          'password_confirmation': passwordConfirmation,
        },
      );
      state = state.copyWith(
        isSubmitting: false,
        infoMessage: 'Password reset successfully. Sign in with your new password.',
      );
      return true;
    } on ApiClientException catch (e) {
      state = state.copyWith(
        isSubmitting: false,
        errorMessage: e.message,
        fieldErrors: e.fieldErrors,
      );
      return false;
    }
  }

  Future<void> resendVerificationEmail() async {
    if (state.isSubmitting) return;
    state = state.copyWith(isSubmitting: true, clearError: true, clearInfo: true);
    try {
      final api = ref.read(apiClientProvider);
      await api.postJson('/auth/email/resend');
      state = state.copyWith(
        isSubmitting: false,
        infoMessage: 'Verification email sent.',
      );
    } on ApiClientException catch (e) {
      state = state.copyWith(isSubmitting: false, errorMessage: e.message);
    }
  }

  Future<List<ConnectedDevice>> fetchDevices() async {
    final api = ref.read(apiClientProvider);
    final response = await api.getJson('/devices');
    final body = response.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(ConnectedDevice.fromJson)
        .toList();
  }

  Future<void> revokeDevice(String devicePublicId) async {
    final api = ref.read(apiClientProvider);
    await api.deleteJson('/devices/$devicePublicId');
  }

  Future<void> logout({bool allDevices = false}) async {
    final api = ref.read(apiClientProvider);
    final storage = ref.read(sessionStorageProvider);
    try {
      await api.postJson('/auth/logout', data: {'all_devices': allDevices});
    } catch (_) {
      // Even offline, always clear local sensitive credentials and caches
    } finally {
      await storage.clearSensitiveSessionAndCaches();
      state = const AuthState(status: AuthSessionStatus.unauthenticated);
    }
  }

  Future<bool> requestAccountDeletion({
    required String currentPassword,
    String? reason,
  }) async {
    if (state.isSubmitting) return false;
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      final api = ref.read(apiClientProvider);
      final storage = ref.read(sessionStorageProvider);
      await api.postJson(
        '/account/deletion-request',
        idempotencyKey: const Uuid().v4(),
        data: {
          'current_password': currentPassword,
          if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
        },
      );
      await storage.clearSensitiveSessionAndCaches();
      state = const AuthState(
        status: AuthSessionStatus.unauthenticated,
        infoMessage:
            'Your account deletion request has been recorded and active sessions revoked.',
      );
      return true;
    } on ApiClientException catch (e) {
      state = state.copyWith(
        isSubmitting: false,
        errorMessage: e.message,
        fieldErrors: e.fieldErrors,
      );
      return false;
    }
  }
}

final authControllerProvider = NotifierProvider<AuthController, AuthState>(
  AuthController.new,
);

class ThemeModeController extends Notifier<ThemeMode> {
  @override
  ThemeMode build() => ThemeMode.system;

  void setFromPreference(String pref) {
    switch (pref) {
      case 'light':
        state = ThemeMode.light;
      case 'dark':
        state = ThemeMode.dark;
      default:
        state = ThemeMode.system;
    }
  }
}

final themeModeControllerProvider = NotifierProvider<ThemeModeController, ThemeMode>(
  ThemeModeController.new,
);
