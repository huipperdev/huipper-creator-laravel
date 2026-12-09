import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';

class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  List<Map<String, dynamic>> _items = const [];
  int _unread = 0;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await ref.read(apiClientProvider).getJson('/notifications');
      final data =
          (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      final list = (data['notifications'] as List<dynamic>?) ?? const [];
      if (mounted) {
        setState(() {
          _unread = (data['unread_count'] as num?)?.toInt() ?? 0;
          _items = list.whereType<Map<String, dynamic>>().toList();
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _markAllRead() async {
    await ref.read(apiClientProvider).postJson('/notifications/read-all');
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Notifications ($_unread unread)'),
        actions: [
          if (_unread > 0)
            TextButton(
              onPressed: _markAllRead,
              child: const Text('Mark all read'),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _items.isEmpty
              ? const Center(child: Text('You are all caught up.'))
              : ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: _items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, idx) {
                    final n = _items[idx];
                    return Card(
                      child: ListTile(
                        title: Text((n['title'] ?? '') as String),
                        subtitle: Text((n['body'] ?? '') as String),
                        trailing: Chip(
                          label: Text((n['category'] ?? 'system') as String),
                        ),
                      ),
                    );
                  },
                ),
    );
  }
}

class ReferralsScreen extends ConsumerStatefulWidget {
  const ReferralsScreen({super.key});

  @override
  ConsumerState<ReferralsScreen> createState() => _ReferralsScreenState();
}

class _ReferralsScreenState extends ConsumerState<ReferralsScreen> {
  String _code = '';
  int _attributionsCount = 0;
  int _rewardsCount = 0;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await ref.read(apiClientProvider).getJson('/referrals');
      final data =
          (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      if (mounted) {
        setState(() {
          _code = (data['referral_code'] ?? '') as String;
          _attributionsCount =
              ((data['attributions'] as List<dynamic>?) ?? const []).length;
          _rewardsCount =
              ((data['rewards'] as List<dynamic>?) ?? const []).length;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Referrals')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Your Referral Code',
                          style: Theme.of(context)
                              .textTheme
                              .titleMedium
                              ?.copyWith(fontWeight: FontWeight.bold),
                        ),
                        const SizedBox(height: 8),
                        SelectableText(
                          _code.isEmpty ? 'Unavailable' : _code,
                          style: Theme.of(context)
                              .textTheme
                              .headlineSmall
                              ?.copyWith(fontWeight: FontWeight.bold),
                        ),
                        const SizedBox(height: 8),
                        const Text(
                          'Share your code. Qualifying purchases within 30 days unlock platform-funded non-cash rewards.',
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                Card(
                  child: ListTile(
                    title: const Text('Attributed Invitees'),
                    trailing: Text('$_attributionsCount'),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Non-Cash Rewards Granted'),
                    trailing: Text('$_rewardsCount'),
                  ),
                ),
              ],
            ),
    );
  }
}

class SupportTicketsScreen extends ConsumerStatefulWidget {
  const SupportTicketsScreen({super.key});

  @override
  ConsumerState<SupportTicketsScreen> createState() =>
      _SupportTicketsScreenState();
}

class _SupportTicketsScreenState extends ConsumerState<SupportTicketsScreen> {
  final _subjectCtrl = TextEditingController();
  final _bodyCtrl = TextEditingController();
  List<Map<String, dynamic>> _tickets = const [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _subjectCtrl.dispose();
    _bodyCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res =
          await ref.read(apiClientProvider).getJson('/support/tickets');
      final data =
          (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      final list = (data['tickets'] as List<dynamic>?) ?? const [];
      if (mounted) {
        setState(() {
          _tickets = list.whereType<Map<String, dynamic>>().toList();
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submit() async {
    if (_subjectCtrl.text.trim().length < 4 ||
        _bodyCtrl.text.trim().length < 8) {
      return;
    }
    await ref.read(apiClientProvider).postJson(
      '/support/tickets',
      data: {
        'category': 'billing',
        'subject': _subjectCtrl.text.trim(),
        'body': _bodyCtrl.text.trim(),
      },
    );
    _subjectCtrl.clear();
    _bodyCtrl.clear();
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Help & Support')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Open a Support Ticket',
                    style: Theme.of(context)
                        .textTheme
                        .titleMedium
                        ?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _subjectCtrl,
                    decoration: const InputDecoration(labelText: 'Subject'),
                  ),
                  const SizedBox(height: 8),
                  TextField(
                    controller: _bodyCtrl,
                    maxLines: 3,
                    decoration:
                        const InputDecoration(labelText: 'How can we help?'),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: _submit,
                    child: const Text('Submit Ticket'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (_loading)
            const Center(child: CircularProgressIndicator())
          else
            for (final t in _tickets)
              Card(
                child: ListTile(
                  title: Text((t['subject'] ?? '') as String),
                  subtitle: Text((t['category'] ?? 'other') as String),
                  trailing: Chip(label: Text((t['status'] ?? 'open') as String)),
                ),
              ),
        ],
      ),
    );
  }
}

class CreatorEarningsScreen extends ConsumerStatefulWidget {
  const CreatorEarningsScreen({super.key});

  @override
  ConsumerState<CreatorEarningsScreen> createState() =>
      _CreatorEarningsScreenState();
}

class _CreatorEarningsScreenState extends ConsumerState<CreatorEarningsScreen> {
  Map<String, dynamic> _summary = const {};
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res =
          await ref.read(apiClientProvider).getJson('/creator/earnings');
      final data =
          (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      if (mounted) {
        setState(() {
          _summary = data;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  String _fmt(dynamic minor) {
    final v = (minor as num?)?.toInt() ?? 0;
    return '\$${(v / 100).toStringAsFixed(2)}';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Creator Earnings')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: ListTile(
                    title: const Text('Available Balance'),
                    trailing: Text(
                      _fmt(_summary['available_minor']),
                      style: Theme.of(context)
                          .textTheme
                          .titleMedium
                          ?.copyWith(fontWeight: FontWeight.bold),
                    ),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Pending Settlement'),
                    trailing: Text(_fmt(_summary['pending_minor'])),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Reserve / Hold'),
                    trailing: Text(_fmt(_summary['reserve_minor'])),
                  ),
                ),
              ],
            ),
    );
  }
}
