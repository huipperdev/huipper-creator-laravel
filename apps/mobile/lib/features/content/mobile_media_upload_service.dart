import 'package:crypto/crypto.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';

/// PRD Section 10: Picks a device photo or video via image_picker, computes SHA-256,
/// uploads in bounded chunks to /api/v1/uploads, and returns the finalized media public_id.
class MobileMediaUploadService {
  MobileMediaUploadService({
    required this.apiClient,
    ImagePicker? picker,
  }) : _picker = picker ?? ImagePicker();

  final CreatorApiClient apiClient;
  final ImagePicker _picker;

  Future<String?> pickAndUploadImage({
    required String purpose,
    void Function(double progress)? onProgress,
  }) async {
    final file = await _picker.pickImage(source: ImageSource.gallery, imageQuality: 90);
    if (file == null) return null;
    final bytes = await file.readAsBytes();
    return uploadBytes(
      bytes: bytes,
      filename: file.name,
      mimeType: _inferMime(file.name, fallback: 'image/jpeg'),
      purpose: purpose,
      onProgress: onProgress,
    );
  }

  Future<String?> pickAndUploadVideo({
    required String purpose,
    void Function(double progress)? onProgress,
  }) async {
    final file = await _picker.pickVideo(source: ImageSource.gallery);
    if (file == null) return null;
    final bytes = await file.readAsBytes();
    return uploadBytes(
      bytes: bytes,
      filename: file.name,
      mimeType: _inferMime(file.name, fallback: 'video/mp4'),
      purpose: purpose,
      onProgress: onProgress,
    );
  }

  Future<String> uploadBytes({
    required List<int> bytes,
    required String filename,
    required String mimeType,
    required String purpose,
    String? altText,
    void Function(double progress)? onProgress,
  }) async {
    final checksum = sha256.convert(bytes).toString();
    final initRes = await apiClient.postJson(
      '/uploads',
      data: {
        'purpose': purpose,
        'original_filename': filename,
        'declared_mime': mimeType,
        'byte_size': bytes.length,
        'sha256_checksum': checksum,
      },
    );
    final initData = (initRes['data'] as Map<String, dynamic>?) ?? const {};
    final uploadId = initData['upload_public_id']?.toString() ?? '';

    const chunkSize = 1024 * 1024;
    for (var offset = 0; offset < bytes.length; offset += chunkSize) {
      final end = (offset + chunkSize > bytes.length) ? bytes.length : offset + chunkSize;
      await apiClient.putBytes(
        '/uploads/$uploadId/chunk',
        bytes.sublist(offset, end),
        onSendProgress: (sent, _) {
          if (bytes.isNotEmpty) {
            onProgress?.call(((offset + sent) / bytes.length).clamp(0.0, 1.0));
          }
        },
      );
    }
    onProgress?.call(1.0);

    final doneRes = await apiClient.postJson(
      '/uploads/$uploadId/complete',
      data: {
        if (altText != null && altText.trim().isNotEmpty) 'alt_text': altText.trim(),
      },
    );
    final doneData = (doneRes['data'] as Map<String, dynamic>?) ?? const {};
    return doneData['media_public_id']?.toString() ?? '';
  }

  String _inferMime(String name, {required String fallback}) {
    final lower = name.toLowerCase();
    if (lower.endsWith('.png')) return 'image/png';
    if (lower.endsWith('.webp')) return 'image/webp';
    if (lower.endsWith('.jpg') || lower.endsWith('.jpeg')) return 'image/jpeg';
    if (lower.endsWith('.mov')) return 'video/quicktime';
    if (lower.endsWith('.webm')) return 'video/webm';
    if (lower.endsWith('.mp4')) return 'video/mp4';
    return fallback;
  }
}

final mobileMediaUploadServiceProvider = Provider<MobileMediaUploadService>(
  (ref) => MobileMediaUploadService(apiClient: ref.watch(apiClientProvider)),
);
