import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../bootstrap/bootstrap_service.dart';
import '../account/account_settings_and_legal_screens.dart';

/// Server-minted short-lived (5-minute) Agora RTC session credentials.
class RtcSessionCredentials {
  const RtcSessionCredentials({
    required this.appId,
    required this.channelName,
    required this.rtcToken,
    required this.uid,
    required this.role,
  });

  final String appId;
  final String channelName;
  final String rtcToken;
  final String uid;
  final String role;

  factory RtcSessionCredentials.fromJson(Map<String, dynamic> json) =>
      RtcSessionCredentials(
        appId: json['app_id']?.toString() ?? 'agora_sandbox_app',
        channelName: json['channel_name']?.toString() ?? '',
        rtcToken: json['rtc_token']?.toString() ?? '',
        uid: json['uid']?.toString() ?? '',
        role: json['role']?.toString() ?? 'subscriber',
      );
}

/// Engine abstraction so `agora_rtc_engine` can plug directly into physical store builds
/// without breaking headless widget tests or CI.
abstract class MobileRtcEngineAdapter {
  Future<String> join(RtcSessionCredentials credentials);
  Future<void> setMicMuted(bool muted);
  Future<void> setCameraOff(bool off);
  Future<void> leave();
}

class SandboxMobileRtcEngineAdapter implements MobileRtcEngineAdapter {
  const SandboxMobileRtcEngineAdapter();

  @override
  Future<String> join(RtcSessionCredentials credentials) async {
    return credentials.appId == 'agora_sandbox_app' ? 'sandbox_connected' : 'rtc_ready';
  }

  @override
  Future<void> setMicMuted(bool muted) async {}

  @override
  Future<void> setCameraOff(bool off) async {}

  @override
  Future<void> leave() async {}
}

/// PRD Section 17: Mobile Live Stream & 1:1 Call Stage consuming short-lived signed RTC tokens.
class MobileRtcStageScreen extends ConsumerStatefulWidget {
  const MobileRtcStageScreen({
    super.key,
    required this.title,
    required this.credentials,
    this.livePublicId,
    this.callPublicId,
    this.engine = const SandboxMobileRtcEngineAdapter(),
  });

  final String title;
  final RtcSessionCredentials credentials;
  final String? livePublicId;
  final String? callPublicId;
  final MobileRtcEngineAdapter engine;

  @override
  ConsumerState<MobileRtcStageScreen> createState() => _MobileRtcStageScreenState();
}

class _MobileRtcStageScreenState extends ConsumerState<MobileRtcStageScreen> {
  final _chatCtrl = TextEditingController();
  final List<String> _chatLog = [];
  String _state = 'connecting';
  bool _micMuted = false;
  bool _camOff = false;
  bool _chatDisabled = false;
  bool _reconnecting = false;
  Timer? _renewTimer;

  @override
  void initState() {
    super.initState();
    _join();
    _renewTimer = Timer.periodic(const Duration(minutes: 4), (_) => _renewToken());
  }

  @override
  void dispose() {
    _renewTimer?.cancel();
    widget.engine.leave();
    _chatCtrl.dispose();
    super.dispose();
  }

  Future<void> _renewToken() async {
    try {
      final api = ref.read(apiClientProvider);
      if (widget.livePublicId != null) {
        await api.postJson('/live/${widget.livePublicId}/renew');
      } else if (widget.callPublicId != null) {
        await api.postJson('/calls/${widget.callPublicId}/token');
      }
    } catch (_) {}
  }

  Future<void> _toggleHostChat() async {
    if (widget.livePublicId == null) return;
    final next = !_chatDisabled;
    try {
      await ref.read(apiClientProvider).postJson(
        '/live/${widget.livePublicId}/chat-toggle',
        data: {'chat_disabled': next},
      );
      if (mounted) setState(() => _chatDisabled = next);
    } catch (_) {}
  }

  Future<void> _toggleHostReconnect() async {
    if (widget.livePublicId == null) return;
    final next = !_reconnecting;
    try {
      await ref.read(apiClientProvider).postJson(
        '/live/${widget.livePublicId}/${next ? 'reconnecting' : 'reconnected'}',
      );
      if (mounted) setState(() => _reconnecting = next);
    } catch (_) {}
  }

  Future<void> _requestVideoUpgrade() async {
    if (widget.callPublicId == null) return;
    try {
      await ref
          .read(apiClientProvider)
          .postJson('/calls/${widget.callPublicId}/video-upgrade/request');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Video upgrade request sent.')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Video upgrade unavailable: $e')),
        );
      }
    }
  }

  Future<void> _join() async {
    final status = await widget.engine.join(widget.credentials);
    if (!mounted) return;
    setState(() => _state = status);
  }

  Future<void> _sendLiveChat() async {
    final text = _chatCtrl.text.trim();
    if (text.isEmpty || widget.livePublicId == null) return;
    _chatCtrl.clear();
    try {
      await ref.read(apiClientProvider).postJson(
        '/live/${widget.livePublicId}/chat',
        data: {'body': text},
      );
      if (!mounted) return;
      setState(() => _chatLog.add('You: $text'));
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Chat failed: $e')));
      }
    }
  }

  Future<void> _leave() async {
    await widget.engine.leave();
    if (widget.callPublicId != null) {
      await ref.read(apiClientProvider).postJson('/calls/${widget.callPublicId}/end').catchError((_) => <String, dynamic>{});
    } else if (widget.livePublicId != null && widget.credentials.role == 'publisher') {
      await ref.read(apiClientProvider).postJson('/live/${widget.livePublicId}/end').catchError((_) => <String, dynamic>{});
    }
    if (mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final isPublisher = widget.credentials.role == 'publisher';

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.title),
        actions: [
          if (widget.livePublicId != null && !isPublisher)
            IconButton(
              tooltip: 'Report Live Stream',
              onPressed: () => showReportTargetDialog(
                context: context,
                ref: ref,
                targetType: 'live_session',
                targetPublicId: widget.livePublicId!,
              ),
              icon: const Icon(Icons.flag_outlined),
            ),
          if (widget.livePublicId != null && isPublisher) ...[
            IconButton(
              tooltip: _chatDisabled ? 'Enable Chat' : 'Disable Chat',
              onPressed: _toggleHostChat,
              icon: Icon(_chatDisabled ? Icons.comments_disabled : Icons.chat_outlined),
            ),
            IconButton(
              tooltip: _reconnecting ? 'Resume Stream' : 'Pause / Reconnect',
              onPressed: _toggleHostReconnect,
              icon: Icon(_reconnecting ? Icons.play_arrow : Icons.sync_problem_outlined),
            ),
          ],
          if (widget.callPublicId != null)
            IconButton(
              tooltip: 'Request Video Upgrade',
              onPressed: _requestVideoUpgrade,
              icon: const Icon(Icons.video_call_outlined),
            ),
          IconButton(
            tooltip: 'Leave',
            onPressed: _leave,
            icon: Icon(Icons.call_end, color: scheme.error),
          ),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            flex: 3,
            child: Container(
              width: double.infinity,
              margin: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: scheme.outline),
                color: scheme.surfaceContainerHighest,
              ),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(Icons.podcasts, size: 48, color: scheme.primary),
                  const SizedBox(height: 12),
                  Text(
                    'Channel: ${widget.credentials.channelName}',
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 6),
                  Text('Role: ${widget.credentials.role} • Status: $_state'),
                ],
              ),
            ),
          ),
          if (isPublisher)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  IconButton.filledTonal(
                    onPressed: () {
                      setState(() => _micMuted = !_micMuted);
                      widget.engine.setMicMuted(_micMuted);
                    },
                    icon: Icon(_micMuted ? Icons.mic_off : Icons.mic),
                  ),
                  const SizedBox(width: 16),
                  IconButton.filledTonal(
                    onPressed: () {
                      setState(() => _camOff = !_camOff);
                      widget.engine.setCameraOff(_camOff);
                    },
                    icon: Icon(_camOff ? Icons.videocam_off : Icons.videocam),
                  ),
                  const SizedBox(width: 16),
                  FilledButton.icon(
                    onPressed: _leave,
                    icon: const Icon(Icons.call_end),
                    label: const Text('Leave'),
                  ),
                ],
              ),
            ),
          if (widget.livePublicId != null)
            Expanded(
              flex: 2,
              child: Column(
                children: [
                  Expanded(
                    child: ListView.builder(
                      padding: const EdgeInsets.all(12),
                      itemCount: _chatLog.length,
                      itemBuilder: (_, i) => Padding(
                        padding: const EdgeInsets.only(bottom: 4),
                        child: Text(_chatLog[i]),
                      ),
                    ),
                  ),
                  SafeArea(
                    top: false,
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(12, 4, 12, 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: _chatCtrl,
                              decoration: const InputDecoration(hintText: 'Send live chat...'),
                            ),
                          ),
                          IconButton(
                            onPressed: _sendLiveChat,
                            icon: const Icon(Icons.send),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
