import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';
import 'chat_thread_screen.dart';
import 'communication_models.dart';
import 'communication_repository.dart';
import 'mobile_rtc_stage_screen.dart';

class MessagesAndCallsHubView extends ConsumerStatefulWidget {
  const MessagesAndCallsHubView({super.key});

  @override
  ConsumerState<MessagesAndCallsHubView> createState() =>
      _MessagesAndCallsHubViewState();
}

class _MessagesAndCallsHubViewState
    extends ConsumerState<MessagesAndCallsHubView> {
  late Future<List<ConversationSummary>> _conversationsFuture;
  late Future<List<LiveSessionSummary>> _liveFuture;

  @override
  void initState() {
    super.initState();
    final repo = ref.read(communicationRepositoryProvider);
    _conversationsFuture = repo.fetchConversations();
    _liveFuture = repo.fetchLiveSessions();
  }

  void _refresh() {
    final repo = ref.read(communicationRepositoryProvider);
    setState(() {
      _conversationsFuture = repo.fetchConversations();
      _liveFuture = repo.fetchLiveSessions();
    });
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return RefreshIndicator(
      onRefresh: () async => _refresh(),
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Live Now (Agora RTC)',
                style: Theme.of(context)
                    .textTheme
                    .titleMedium
                    ?.copyWith(fontWeight: FontWeight.bold),
              ),
              TextButton.icon(
                onPressed: () async {
                  final titleCtrl = TextEditingController();
                  String accessMode = 'public';
                  final start = await showDialog<bool>(
                    context: context,
                    builder: (ctx) => StatefulBuilder(
                      builder: (ctx, setDlg) => AlertDialog(
                        title: const Text('Start Live Stream'),
                        content: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            TextField(
                              controller: titleCtrl,
                              decoration: const InputDecoration(labelText: 'Stream Title'),
                            ),
                            const SizedBox(height: 10),
                            DropdownButtonFormField<String>(
                              initialValue: accessMode,
                              decoration: const InputDecoration(labelText: 'Audience'),
                              items: const [
                                DropdownMenuItem(value: 'public', child: Text('Public')),
                                DropdownMenuItem(value: 'followers', child: Text('Followers Only')),
                                DropdownMenuItem(value: 'subscribers', child: Text('Subscribers Only')),
                              ],
                              onChanged: (v) {
                                if (v != null) setDlg(() => accessMode = v);
                              },
                            ),
                          ],
                        ),
                        actions: [
                          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
                          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Go Live')),
                        ],
                      ),
                    ),
                  );
                  if (start == true && titleCtrl.text.trim().length >= 3 && context.mounted) {
                    try {
                      final res = await ref.read(apiClientProvider).postJson(
                        '/live',
                        data: {'title': titleCtrl.text.trim(), 'access_mode': accessMode},
                      );
                      final data = (res['data'] as Map<String, dynamic>?) ?? const {};
                      final rtc = (data['rtc'] as Map<String, dynamic>?) ?? const {};
                      final liveId = data['live_public_id']?.toString();
                      if (context.mounted && rtc.isNotEmpty) {
                        await Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => MobileRtcStageScreen(
                              title: titleCtrl.text.trim(),
                              livePublicId: liveId,
                              credentials: RtcSessionCredentials.fromJson(rtc),
                            ),
                          ),
                        );
                        _refresh();
                      }
                    } catch (e) {
                      if (context.mounted) {
                        ScaffoldMessenger.of(context).showSnackBar(
                          SnackBar(content: Text('Cannot start live: $e')),
                        );
                      }
                    }
                  }
                  titleCtrl.dispose();
                },
                icon: const Icon(Icons.podcasts, size: 18),
                label: const Text('Go Live'),
              ),
            ],
          ),
          const SizedBox(height: 8),
          FutureBuilder<List<LiveSessionSummary>>(
            future: _liveFuture,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Card(
                  child: Padding(
                    padding: EdgeInsets.all(16),
                    child: Center(child: CircularProgressIndicator()),
                  ),
                );
              }
              final sessions = snapshot.data ?? const [];
              if (sessions.isEmpty) {
                return const Card(
                  child: Padding(
                    padding: EdgeInsets.all(16),
                    child: Text('No live creator streams right now.'),
                  ),
                );
              }
              return Column(
                children: [
                  for (final s in sessions)
                    Card(
                      child: ListTile(
                        leading: Icon(Icons.podcasts, color: scheme.error),
                        title: Text(s.title),
                        subtitle: Text(
                          '@${s.creatorUsername} • ${s.accessMode} • ${s.viewerCountCurrent} watching',
                        ),
                        trailing: Chip(label: Text(s.status.toUpperCase())),
                        onTap: () async {
                          try {
                            final res = await ref
                                .read(apiClientProvider)
                                .postJson('/live/${s.publicId}/join');
                            final data = (res['data'] as Map<String, dynamic>?) ?? const {};
                            final rtc = (data['rtc'] as Map<String, dynamic>?) ?? const {};
                            if (!context.mounted) return;
                            await Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => MobileRtcStageScreen(
                                  title: s.title,
                                  livePublicId: s.publicId,
                                  credentials: RtcSessionCredentials.fromJson(rtc),
                                ),
                              ),
                            );
                          } catch (e) {
                            if (!context.mounted) return;
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(content: Text('Unable to join live stream: $e')),
                            );
                          }
                        },
                      ),
                    ),
                ],
              );
            },
          ),
          const SizedBox(height: 20),
          Text(
            '1:1 Conversations & Calls',
            style: Theme.of(context)
                .textTheme
                .titleMedium
                ?.copyWith(fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          FutureBuilder<List<ConversationSummary>>(
            future: _conversationsFuture,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Card(
                  child: Padding(
                    padding: EdgeInsets.all(16),
                    child: Center(child: CircularProgressIndicator()),
                  ),
                );
              }
              final items = snapshot.data ?? const [];
              if (items.isEmpty) {
                return const Card(
                  child: Padding(
                    padding: EdgeInsets.all(16),
                    child: Text(
                      'No conversations yet. Visit a creator profile to start a chat or free 1:1 call.',
                    ),
                  ),
                );
              }
              return Column(
                children: [
                  for (final c in items)
                    Card(
                      child: ListTile(
                        leading: CircleAvatar(
                          backgroundColor: scheme.primary,
                          foregroundColor: scheme.onPrimary,
                          child: Text(
                            c.counterpartyDisplayName.isNotEmpty
                                ? c.counterpartyDisplayName[0].toUpperCase()
                                : 'C',
                          ),
                        ),
                        title: Text(c.counterpartyDisplayName),
                        subtitle: Text('@${c.counterpartyUsername}'),
                        trailing: c.unreadCount > 0
                            ? Badge(label: Text('${c.unreadCount}'))
                            : const Icon(Icons.chevron_right),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => ChatThreadScreen(conversation: c),
                          ),
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}
