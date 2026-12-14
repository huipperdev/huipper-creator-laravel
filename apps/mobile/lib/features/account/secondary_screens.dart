import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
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

  Future<void> _markOneRead(String publicId) async {
    await ref.read(apiClientProvider).postJson('/notifications/$publicId/read');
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
                    final isRead = n['is_read'] == true || n['read_at_utc'] != null;
                    final pid = n['public_id']?.toString() ?? '';
                    return Card(
                      child: ListTile(
                        leading: Icon(
                          isRead ? Icons.mark_email_read_outlined : Icons.circle,
                          size: isRead ? 20 : 12,
                          color: isRead ? null : Theme.of(context).colorScheme.primary,
                        ),
                        title: Text(
                          (n['title'] ?? '') as String,
                          style: TextStyle(
                            fontWeight: isRead ? FontWeight.normal : FontWeight.bold,
                          ),
                        ),
                        subtitle: Text((n['body'] ?? '') as String),
                        trailing: Chip(
                          label: Text((n['category'] ?? 'system') as String),
                        ),
                        onTap: !isRead && pid.isNotEmpty
                            ? () => _markOneRead(pid)
                            : null,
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
  final _claimCtrl = TextEditingController();
  String _code = '';
  int _attributionsCount = 0;
  int _rewardsCount = 0;
  bool _loading = true;
  String? _feedback;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _claimCtrl.dispose();
    super.dispose();
  }

  Future<void> _claimCode() async {
    final code = _claimCtrl.text.trim();
    if (code.length < 4) return;
    try {
      await ref.read(apiClientProvider).postJson('/referrals/claim', data: {'referral_code': code});
      _claimCtrl.clear();
      if (mounted) {
        setState(() => _feedback = 'Referral code claimed!');
      }
      await _load();
    } catch (e) {
      if (mounted) setState(() => _feedback = 'Claim failed: $e');
    }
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
                        const SizedBox(height: 10),
                        OutlinedButton.icon(
                          onPressed: _code.isEmpty
                              ? null
                              : () async {
                                  await Clipboard.setData(ClipboardData(text: _code));
                                  if (context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      const SnackBar(content: Text('Referral code copied.')),
                                    );
                                  }
                                },
                          icon: const Icon(Icons.copy, size: 18),
                          label: const Text('Copy Code'),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        TextField(
                          controller: _claimCtrl,
                          decoration: const InputDecoration(
                            labelText: 'Claim a Friend\'s Referral Code',
                          ),
                        ),
                        const SizedBox(height: 8),
                        FilledButton(
                          onPressed: _claimCode,
                          child: const Text('Claim Referral Code'),
                        ),
                        if (_feedback != null) ...[
                          const SizedBox(height: 8),
                          Text(_feedback!),
                        ],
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
  String _category = 'billing';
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
        'category': _category,
        'subject': _subjectCtrl.text.trim(),
        'body': _bodyCtrl.text.trim(),
      },
    );
    _subjectCtrl.clear();
    _bodyCtrl.clear();
    await _load();
  }

  Future<void> _openTicketReplyDialog(String ticketPublicId, String subject) async {
    final replyCtrl = TextEditingController();
    List<Map<String, dynamic>> threadMessages = const [];
    try {
      final detailRes = await ref.read(apiClientProvider).getJson('/support/tickets/$ticketPublicId');
      final rawMsgs = ((detailRes.data?['data'] as Map<String, dynamic>?)?['messages'] as List?) ?? const [];
      threadMessages = rawMsgs.whereType<Map<String, dynamic>>().toList();
    } catch (_) {}
    if (!mounted) {
      replyCtrl.dispose();
      return;
    }
    final send = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Ticket: $subject'),
        content: SizedBox(
          width: double.maxFinite,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (threadMessages.isNotEmpty) ...[
                  for (final m in threadMessages)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(8),
                          color: Theme.of(ctx).colorScheme.surfaceContainerHighest,
                        ),
                        child: Padding(
                          padding: const EdgeInsets.all(8),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                (m['sender_role'] ?? m['sender_username'] ?? 'User').toString(),
                                style: Theme.of(ctx).textTheme.labelSmall,
                              ),
                              const SizedBox(height: 2),
                              Text((m['body'] ?? '').toString()),
                            ],
                          ),
                        ),
                      ),
                    ),
                  const Divider(),
                ],
                TextField(
                  controller: replyCtrl,
                  maxLines: 3,
                  decoration: const InputDecoration(labelText: 'Write your reply'),
                ),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Send Reply')),
        ],
      ),
    );
    if (send == true && replyCtrl.text.trim().isNotEmpty) {
      await ref.read(apiClientProvider).postJson(
        '/support/tickets/$ticketPublicId/replies',
        data: {'body': replyCtrl.text.trim()},
      );
      await _load();
    }
    replyCtrl.dispose();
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
                  DropdownButtonFormField<String>(
                    initialValue: _category,
                    decoration: const InputDecoration(labelText: 'Category'),
                    items: const [
                      DropdownMenuItem(value: 'billing', child: Text('Billing & Purchases')),
                      DropdownMenuItem(value: 'account', child: Text('Account & Access')),
                      DropdownMenuItem(value: 'messaging_refund', child: Text('Messaging & Refunds')),
                      DropdownMenuItem(value: 'safety', child: Text('Safety & Abuse')),
                      DropdownMenuItem(value: 'technical', child: Text('Technical Issue')),
                      DropdownMenuItem(value: 'other', child: Text('Other')),
                    ],
                    onChanged: (v) {
                      if (v != null) setState(() => _category = v);
                    },
                  ),
                  const SizedBox(height: 8),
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
                  subtitle: Text('${t['category'] ?? 'other'} • Tap to reply'),
                  trailing: Chip(label: Text((t['status'] ?? 'open') as String)),
                  onTap: () => _openTicketReplyDialog(
                    t['public_id']?.toString() ?? '',
                    t['subject']?.toString() ?? 'Ticket',
                  ),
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

  String _fmtMoney(dynamic field, dynamic legacyMinor) {
    if (field is Map<String, dynamic>) {
      final formatted = field['formatted']?.toString();
      if (formatted != null && formatted.isNotEmpty) return formatted;
      final minor = (field['amount_minor'] as num?)?.toInt() ?? 0;
      return '\$${(minor / 100).toStringAsFixed(2)}';
    }
    final v = (legacyMinor as num?)?.toInt() ?? 0;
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
                      _fmtMoney(_summary['available_balance'], _summary['available_minor']),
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
                    trailing: Text(
                      _fmtMoney(_summary['pending_earnings'], _summary['pending_minor']),
                    ),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Reserve / Hold'),
                    trailing: Text(
                      _fmtMoney(_summary['dispute_reserve'], _summary['reserve_minor']),
                    ),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Gross Sales'),
                    trailing: Text(
                      _fmtMoney(_summary['gross_sales'], null),
                    ),
                  ),
                ),
                Card(
                  child: ListTile(
                    title: const Text('Total Paid Out'),
                    trailing: Text(
                      _fmtMoney(_summary['paid_out_total'], null),
                    ),
                  ),
                ),
              ],
            ),
    );
  }
}
