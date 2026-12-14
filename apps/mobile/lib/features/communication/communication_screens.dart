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
          Text(
            'Live Now (Agora RTC)',
            style: Theme.of(context)
                .textTheme
                .titleMedium
                ?.copyWith(fontWeight: FontWeight.bold),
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
