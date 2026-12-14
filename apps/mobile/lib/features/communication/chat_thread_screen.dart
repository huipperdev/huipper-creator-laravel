import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';
import '../../bootstrap/bootstrap_service.dart';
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
  final _uuid = const Uuid();
  List<ChatMessageItem> _messages = const [];
  bool _loading = true;
  bool _sending = false;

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
    super.dispose();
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
    if (body.isEmpty || _sending) return;
    setState(() => _sending = true);
    try {
      final api = ref.read(apiClientProvider);
      await api.postJson(
        '/conversations/${widget.conversation.publicId}/messages',
        data: {
          'body': body,
          'client_message_uuid': _uuid.v4(),
        },
      );
      _composerCtrl.clear();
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
                                      Text(
                                        m.deliveryStatus,
                                        style: Theme.of(context)
                                            .textTheme
                                            .labelSmall,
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
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
              child: Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: _composerCtrl,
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
            ),
          ),
        ],
      ),
    );
  }
}
