import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../account/account_settings_and_legal_screens.dart';
import '../content/mobile_media_upload_service.dart';
import 'communication_models.dart';
import 'mobile_rtc_stage_screen.dart';

class ChatMessageItem {
  const ChatMessageItem({
    required this.publicId,
    required this.senderUsername,
    required this.messageType,
    required this.isLocked,
    required this.isUnlocked,
    required this.unlockPriceMinor,
    required this.body,
    required this.deliveryStatus,
  });

  final String publicId;
  final String senderUsername;
  final String messageType;
  final bool isLocked;
  final bool isUnlocked;
  final int? unlockPriceMinor;
  final String? body;
  final String deliveryStatus;

  factory ChatMessageItem.fromJson(Map<String, dynamic> json) {
    return ChatMessageItem(
      publicId: (json['public_id'] ?? '') as String,
      senderUsername: (json['sender_username'] ?? 'user') as String,
      messageType: (json['message_type'] ?? 'text') as String,
      isLocked: (json['is_locked'] as bool?) ?? false,
      isUnlocked: (json['is_unlocked'] as bool?) ?? true,
      unlockPriceMinor: (json['unlock_price_minor'] as num?)?.toInt(),
      body: json['body'] as String?,
      deliveryStatus: (json['delivery_status'] ?? 'delivered') as String,
    );
  }
}

class ChatThreadScreen extends ConsumerStatefulWidget {
  const ChatThreadScreen({
    super.key,
    required this.conversation,
    this.initialMessages,
  });

  final ConversationSummary conversation;
  final List<ChatMessageItem>? initialMessages;

  @override
  ConsumerState<ChatThreadScreen> createState() => _ChatThreadScreenState();
}

class _ChatThreadScreenState extends ConsumerState<ChatThreadScreen> {
  final _composerCtrl = TextEditingController();
  final _lockPriceCtrl = TextEditingController(text: '499');
  final _uuid = const Uuid();
  List<ChatMessageItem> _messages = const [];
  final List<String> _pendingMediaIds = [];
  bool _loading = true;
  bool _sending = false;
  bool _lockMessage = false;
  bool _paidSendMode = false;
  bool _paidSendAck = false;
  DateTime _lastTypingAt = DateTime.fromMillisecondsSinceEpoch(0);

  @override
  void initState() {
    super.initState();
    if (widget.initialMessages != null) {
      _messages = widget.initialMessages!;
      _loading = false;
    } else {
      _loadMessages();
    }
  }

  @override
  void dispose() {
    _composerCtrl.dispose();
    _lockPriceCtrl.dispose();
    super.dispose();
  }

  void _emitTyping() {
    final now = DateTime.now();
    if (now.difference(_lastTypingAt).inSeconds < 3) return;
    _lastTypingAt = now;
    ref
        .read(apiClientProvider)
        .postJson('/conversations/${widget.conversation.publicId}/typing')
        .catchError((_) => <String, dynamic>{});
  }

  Future<void> _attachMedia() async {
    try {
      final id = await ref
          .read(mobileMediaUploadServiceProvider)
          .pickAndUploadImage(purpose: 'message_media');
      if (id != null && id.isNotEmpty && mounted) {
        setState(() => _pendingMediaIds.add(id));
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Attachment failed: $e')),
        );
      }
    }
  }

  Future<void> _loadMessages() async {
    setState(() => _loading = true);
    try {
      final api = ref.read(apiClientProvider);
      final res = await api.getJson(
        '/conversations/${widget.conversation.publicId}/messages',
      );
      final data =
          (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      final list = (data['messages'] as List<dynamic>?) ?? const [];
      if (mounted) {
        setState(() {
          _messages = list
              .whereType<Map<String, dynamic>>()
              .map(ChatMessageItem.fromJson)
              .toList();
          _loading = false;
        });
      }
      await api.postJson('/conversations/${widget.conversation.publicId}/read');
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _sendMessage() async {
    final body = _composerCtrl.text.trim();
    if ((body.isEmpty && _pendingMediaIds.isEmpty) || _sending) return;
    if (_paidSendMode && !_paidSendAck) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Please acknowledge non-guaranteed reply before paying to send.'),
        ),
      );
      return;
    }
    setState(() => _sending = true);
    try {
      final api = ref.read(apiClientProvider);
      if (_paidSendMode) {
        await api.postJson(
          '/conversations/${widget.conversation.publicId}/paid-send',
          data: {
            'body': body,
            'client_message_uuid': _uuid.v4(),
            'non_guaranteed_reply_acknowledged': true,
          },
        );
      } else {
        await api.postJson(
          '/conversations/${widget.conversation.publicId}/messages',
          data: {
            'body': body,
            'client_message_uuid': _uuid.v4(),
            if (_lockMessage) 'is_locked': true,
            if (_lockMessage)
              'unlock_price_minor': int.tryParse(_lockPriceCtrl.text.trim()) ?? 499,
            if (_pendingMediaIds.isNotEmpty) 'media_public_ids': List.of(_pendingMediaIds),
          },
        );
      }
      _composerCtrl.clear();
      setState(() {
        _pendingMediaIds.clear();
        _lockMessage = false;
        _paidSendAck = false;
      });
      await _loadMessages();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Unable to send message: $e')),
        );
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _initiateCall(String callType) async {
    try {
      final api = ref.read(apiClientProvider);
      final res = await api.postJson(
        '/conversations/${widget.conversation.publicId}/calls',
        data: {'call_type': callType},
      );
      final data = (res['data'] as Map<String, dynamic>?) ?? const {};
      final rtc = (data['rtc'] as Map<String, dynamic>?) ?? const {};
      final callId = data['call_public_id']?.toString();
      if (mounted && rtc.isNotEmpty) {
        await Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => MobileRtcStageScreen(
              title: '${callType.toUpperCase()} Call • @${widget.conversation.counterpartyUsername}',
              callPublicId: callId,
              credentials: RtcSessionCredentials.fromJson(rtc),
            ),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Call unavailable: $e')),
        );
      }
    }
  }

  Future<void> _showUnlockDialog(ChatMessageItem msg) async {
    final price = ((msg.unlockPriceMinor ?? 0) / 100).toStringAsFixed(2);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Unlock Locked Message'),
        content: Text(
          'One-time unlock of this message from @${msg.senderUsername} for \$$price. Non-recurring.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(ctx).pop(true),
            child: Text('Unlock \$$price'),
          ),
        ],
      ),
    );
    if (confirmed == true && mounted) {
      final api = ref.read(apiClientProvider);
      await api.postJson(
        '/messages/${msg.publicId}/unlock',
        data: {'provider': 'sandbox_web', 'auto_settle_sandbox': true},
      );
      await _loadMessages();
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(widget.conversation.counterpartyDisplayName),
            Text(
              '@${widget.conversation.counterpartyUsername}',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Start free audio call',
            onPressed: () => _initiateCall('audio'),
            icon: const Icon(Icons.call_outlined),
          ),
          IconButton(
            tooltip: 'Start free video call',
            onPressed: () => _initiateCall('video'),
            icon: const Icon(Icons.videocam_outlined),
          ),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _messages.isEmpty
                    ? const Center(child: Text('No messages yet. Say hello!'))
                    : ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _messages.length,
                        itemBuilder: (context, idx) {
                          final m = _messages[idx];
                          final locked = m.isLocked && !m.isUnlocked;
                          return Card(
                            margin: const EdgeInsets.only(bottom: 10),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    mainAxisAlignment:
                                        MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        '@${m.senderUsername}',
                                        style: Theme.of(context)
                                            .textTheme
                                            .labelMedium
                                            ?.copyWith(
                                              fontWeight: FontWeight.bold,
                                            ),
                                      ),
                                      Row(
                                        children: [
                                          Text(
                                            m.deliveryStatus,
                                            style: Theme.of(context)
                                                .textTheme
                                                .labelSmall,
                                          ),
                                          IconButton(
                                            visualDensity: VisualDensity.compact,
                                            iconSize: 16,
                                            tooltip: 'Report message',
                                            onPressed: () => showReportTargetDialog(
                                              context: context,
                                              ref: ref,
                                              targetType: 'message',
                                              targetPublicId: m.publicId,
                                            ),
                                            icon: const Icon(Icons.flag_outlined),
                                          ),
                                        ],
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  if (locked)
                                    Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceBetween,
                                      children: [
                                        Row(
                                          children: [
                                            Icon(
                                              Icons.lock_outline,
                                              size: 18,
                                              color: scheme.primary,
                                            ),
                                            const SizedBox(width: 6),
                                            Text(
                                              'Locked • \$${((m.unlockPriceMinor ?? 0) / 100).toStringAsFixed(2)}',
                                            ),
                                          ],
                                        ),
                                        FilledButton.tonal(
                                          onPressed: () => _showUnlockDialog(m),
                                          child: const Text('Unlock'),
                                        ),
                                      ],
                                    )
                                  else
                                    Text(m.body ?? ''),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
          ),
          SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 6, 12, 12),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      FilterChip(
                        label: const Text('Lock (Mode A)'),
                        selected: _lockMessage,
                        onSelected: (v) => setState(() {
                          _lockMessage = v;
                          if (v) _paidSendMode = false;
                        }),
                      ),
                      const SizedBox(width: 8),
                      FilterChip(
                        label: const Text('Paid Send (Mode B)'),
                        selected: _paidSendMode,
                        onSelected: (v) => setState(() {
                          _paidSendMode = v;
                          if (v) _lockMessage = false;
                        }),
                      ),
                      if (_pendingMediaIds.isNotEmpty) ...[
                        const SizedBox(width: 8),
                        Chip(label: Text('${_pendingMediaIds.length} media')),
                      ],
                    ],
                  ),
                  if (_lockMessage)
                    Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: TextField(
                        controller: _lockPriceCtrl,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'Unlock price (minor cents)',
                          isDense: true,
                        ),
                      ),
                    ),
                  if (_paidSendMode)
                    CheckboxListTile(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      value: _paidSendAck,
                      onChanged: (v) => setState(() => _paidSendAck = v == true),
                      title: const Text(
                        'I understand paying delivers my message and does not guarantee a reply.',
                        style: TextStyle(fontSize: 12),
                      ),
                    ),
                  const SizedBox(height: 6),
                  Row(
                    children: [
                      IconButton(
                        tooltip: 'Attach image',
                        onPressed: _attachMedia,
                        icon: const Icon(Icons.attach_file),
                      ),
                      Expanded(
                        child: TextField(
                          controller: _composerCtrl,
                          onChanged: (_) => _emitTyping(),
                          decoration: const InputDecoration(
                            hintText: 'Write a message...',
                            border: OutlineInputBorder(),
                            isDense: true,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      FilledButton(
                        onPressed: _sending ? null : _sendMessage,
                        child: const Icon(Icons.send),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
