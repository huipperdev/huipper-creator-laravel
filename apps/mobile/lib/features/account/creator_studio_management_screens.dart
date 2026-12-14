import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../content/mobile_media_upload_service.dart';

/// PRD Sections 08, 12, 15 & 18: Creator Studio Mobile Management
/// (Payout Requests & History, Subscription Plan Editor, Policy Settings, 30-day Archived Stories).
class CreatorStudioManagementScreen extends ConsumerStatefulWidget {
  const CreatorStudioManagementScreen({super.key});

  @override
  ConsumerState<CreatorStudioManagementScreen> createState() =>
      _CreatorStudioManagementScreenState();
}

class _CreatorStudioManagementScreenState
    extends ConsumerState<CreatorStudioManagementScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs;
  final _withdrawAmountCtrl = TextEditingController(text: '5000');
  final _weeklyPriceCtrl = TextEditingController(text: '499');
  final _monthlyPriceCtrl = TextEditingController(text: '1499');
  final _benefitCtrl = TextEditingController(
    text: 'Subscriber-only posts, stories, and priority live access.',
  );
  final _headlineCtrl = TextEditingController();
  final _bioCtrl = TextEditingController();
  final _paidSendPriceCtrl = TextEditingController();

  String _profileMode = 'subscription';
  String _messagePolicy = 'free_eligible';
  String _callPolicy = 'approved_contacts';
  bool _paidSendSubExempt = false;
  bool _uploadingBranding = false;

  List<Map<String, dynamic>> _payouts = const [];
  List<Map<String, dynamic>> _archivedStories = const [];
  bool _loading = true;
  String? _feedback;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: 4, vsync: this);
    _load();
  }

  @override
  void dispose() {
    _tabs.dispose();
    _withdrawAmountCtrl.dispose();
    _weeklyPriceCtrl.dispose();
    _monthlyPriceCtrl.dispose();
    _benefitCtrl.dispose();
    _headlineCtrl.dispose();
    _bioCtrl.dispose();
    _paidSendPriceCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final api = ref.read(apiClientProvider);
      final payoutsRes = await api.getJson('/creator/payouts');
      final archiveRes = await api.getJson('/creator/stories/archive');
      final settingsRes = await api.getJson('/settings');

      final rawPayouts = payoutsRes.data?['data'];
      final payoutsList = rawPayouts is List
          ? rawPayouts
          : ((rawPayouts as Map<String, dynamic>?)?['payouts'] as List?) ?? const [];

      final rawArchive = archiveRes.data?['data'];
      final storiesList = rawArchive is List
          ? rawArchive
          : ((rawArchive as Map<String, dynamic>?)?['stories'] as List?) ?? const [];

      final cp = ((settingsRes.data?['data']
              as Map<String, dynamic>?)?['creator_profile']
          as Map<String, dynamic>?);

      setState(() {
        _payouts = payoutsList.whereType<Map<String, dynamic>>().toList();
        _archivedStories = storiesList.whereType<Map<String, dynamic>>().toList();
        if (cp != null) {
          _headlineCtrl.text = cp['headline']?.toString() ?? '';
          _bioCtrl.text = cp['bio']?.toString() ?? '';
          if (cp['paid_message_send_price_minor'] != null) {
            _paidSendPriceCtrl.text = cp['paid_message_send_price_minor'].toString();
          }
          _profileMode = cp['profile_mode']?.toString() ?? _profileMode;
          _messagePolicy = cp['message_policy']?.toString() ?? _messagePolicy;
          _callPolicy = cp['call_policy']?.toString() ?? _callPolicy;
          _paidSendSubExempt = cp['paid_send_subscriber_exempt'] == true;
        }
        _loading = false;
      });
    } catch (e) {
      setState(() {
        _loading = false;
        _feedback = 'Unable to load creator studio data: $e';
      });
    }
  }

  Future<void> _requestPayout() async {
    final amountMinor = int.tryParse(_withdrawAmountCtrl.text.trim()) ?? 0;
    if (amountMinor < 100) return;
    try {
      await ref.read(apiClientProvider).postJson(
        '/creator/payouts',
        idempotencyKey: const Uuid().v4(),
        data: {'amount_minor': amountMinor, 'currency': 'USD'},
      );
      setState(() => _feedback = 'Payout request reserved atomically.');
      await _load();
    } catch (e) {
      setState(() => _feedback = 'Payout request failed: $e');
    }
  }

  Future<void> _savePlans() async {
    try {
      await ref.read(apiClientProvider).postJson(
        '/creator/plans',
        data: {
          'weekly_price_minor': int.tryParse(_weeklyPriceCtrl.text.trim()),
          'monthly_price_minor': int.tryParse(_monthlyPriceCtrl.text.trim()),
          'benefit_description': _benefitCtrl.text.trim(),
        },
      );
      setState(() => _feedback = 'Subscription plan version published.');
    } catch (e) {
      setState(() => _feedback = 'Plan update failed: $e');
    }
  }

  Future<void> _uploadProfileImage({required String purpose}) async {
    setState(() => _uploadingBranding = true);
    try {
      final mediaId = await ref
          .read(mobileMediaUploadServiceProvider)
          .pickAndUploadImage(purpose: purpose);
      if (mediaId != null && mediaId.isNotEmpty) {
        await ref.read(apiClientProvider).patchJson(
          '/creator/profile',
          data: {
            if (purpose == 'avatar') 'avatar_media_public_id': mediaId,
            if (purpose == 'cover') 'cover_media_public_id': mediaId,
          },
        );
        if (mounted) {
          setState(() => _feedback = 'Updated creator $purpose image.');
        }
      }
    } catch (e) {
      if (mounted) {
        setState(() => _feedback = 'Unable to upload $purpose: $e');
      }
    } finally {
      if (mounted) setState(() => _uploadingBranding = false);
    }
  }

  Future<void> _saveProfilePolicies() async {
    try {
      final paidSendMinor = int.tryParse(_paidSendPriceCtrl.text.trim());
      await ref.read(apiClientProvider).patchJson(
        '/creator/profile',
        data: {
          if (_headlineCtrl.text.trim().isNotEmpty)
            'headline': _headlineCtrl.text.trim(),
          if (_bioCtrl.text.trim().isNotEmpty) 'bio': _bioCtrl.text.trim(),
          'profile_mode': _profileMode,
          'message_policy': _messagePolicy,
          'call_policy': _callPolicy,
          'paid_send_subscriber_exempt': _paidSendSubExempt,
          if (paidSendMinor != null && paidSendMinor >= 100)
            'paid_message_send_price_minor': paidSendMinor,
        },
      );
      setState(() => _feedback = 'Creator profile & policies updated.');
    } catch (e) {
      setState(() => _feedback = 'Profile policy update failed: $e');
    }
  }

  Future<void> _deleteStory(String storyPublicId) async {
    try {
      await ref.read(apiClientProvider).deleteJson('/stories/$storyPublicId');
      await _load();
    } catch (e) {
      setState(() => _feedback = 'Could not delete story: $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Creator Studio Manager'),
        bottom: TabBar(
          controller: _tabs,
          isScrollable: true,
          tabs: const [
            Tab(text: 'Payouts'),
            Tab(text: 'Plans'),
            Tab(text: 'Policies'),
            Tab(text: 'Story Archive'),
          ],
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : Column(
              children: [
                if (_feedback != null)
                  Padding(
                    padding: const EdgeInsets.all(12),
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Text(_feedback!),
                      ),
                    ),
                  ),
                Expanded(
                  child: TabBarView(
                    controller: _tabs,
                    children: [
                      ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          TextField(
                            controller: _withdrawAmountCtrl,
                            keyboardType: TextInputType.number,
                            decoration: const InputDecoration(
                              labelText: 'Withdrawal Amount (minor cents, min 5000)',
                            ),
                          ),
                          const SizedBox(height: 10),
                          FilledButton(
                            onPressed: _requestPayout,
                            child: const Text('Request Atomic Payout'),
                          ),
                          const Divider(height: 28),
                          Text(
                            'Payout History (${_payouts.length})',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 8),
                          for (final p in _payouts)
                            ListTile(
                              title: Text(
                                '${(p['amount'] is Map ? p['amount']['formatted'] : null) ?? p['amount_formatted'] ?? p['amount_minor'] ?? ''} • ${p['status']}',
                              ),
                              subtitle: Text(
                                p['requested_at_utc']?.toString() ?? '',
                              ),
                            ),
                        ],
                      ),
                      ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          TextField(
                            controller: _weeklyPriceCtrl,
                            keyboardType: TextInputType.number,
                            decoration: const InputDecoration(
                              labelText: 'Weekly Price (minor cents)',
                            ),
                          ),
                          const SizedBox(height: 12),
                          TextField(
                            controller: _monthlyPriceCtrl,
                            keyboardType: TextInputType.number,
                            decoration: const InputDecoration(
                              labelText: 'Monthly Price (minor cents)',
                            ),
                          ),
                          const SizedBox(height: 12),
                          TextField(
                            controller: _benefitCtrl,
                            maxLines: 3,
                            decoration: const InputDecoration(
                              labelText: 'Member Benefit Description',
                            ),
                          ),
                          const SizedBox(height: 16),
                          FilledButton(
                            onPressed: _savePlans,
                            child: const Text('Publish Plan Version'),
                          ),
                        ],
                      ),
                      ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton.icon(
                                  onPressed: _uploadingBranding
                                      ? null
                                      : () => _uploadProfileImage(purpose: 'avatar'),
                                  icon: const Icon(Icons.account_circle_outlined, size: 18),
                                  label: const Text('Upload Avatar'),
                                ),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: OutlinedButton.icon(
                                  onPressed: _uploadingBranding
                                      ? null
                                      : () => _uploadProfileImage(purpose: 'cover'),
                                  icon: const Icon(Icons.panorama_outlined, size: 18),
                                  label: const Text('Upload Cover'),
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          TextField(
                            controller: _headlineCtrl,
                            decoration: const InputDecoration(labelText: 'Headline'),
                          ),
                          const SizedBox(height: 12),
                          TextField(
                            controller: _bioCtrl,
                            maxLines: 3,
                            decoration: const InputDecoration(labelText: 'Bio'),
                          ),
                          const SizedBox(height: 12),
                          DropdownButtonFormField<String>(
                            initialValue: _profileMode,
                            decoration: const InputDecoration(labelText: 'Profile Mode'),
                            items: const [
                              DropdownMenuItem(value: 'free', child: Text('Free (+ PPV)')),
                              DropdownMenuItem(value: 'subscription', child: Text('Subscription')),
                            ],
                            onChanged: (v) {
                              if (v != null) setState(() => _profileMode = v);
                            },
                          ),
                          const SizedBox(height: 12),
                          DropdownButtonFormField<String>(
                            initialValue: _messagePolicy,
                            decoration: const InputDecoration(labelText: 'Message Policy'),
                            items: const [
                              DropdownMenuItem(value: 'off', child: Text('Off')),
                              DropdownMenuItem(value: 'free_eligible', child: Text('Free for Eligible')),
                              DropdownMenuItem(value: 'subscribers_only', child: Text('Subscribers Only')),
                              DropdownMenuItem(value: 'paid_sending', child: Text('Paid Sending')),
                            ],
                            onChanged: (v) {
                              if (v != null) setState(() => _messagePolicy = v);
                            },
                          ),
                          if (_messagePolicy == 'paid_sending') ...[
                            const SizedBox(height: 12),
                            TextField(
                              controller: _paidSendPriceCtrl,
                              keyboardType: TextInputType.number,
                              decoration: const InputDecoration(
                                labelText: 'Paid Send Price (minor cents, min 100)',
                              ),
                            ),
                          ],
                          const SizedBox(height: 12),
                          DropdownButtonFormField<String>(
                            initialValue: _callPolicy,
                            decoration: const InputDecoration(labelText: '1:1 Call Policy'),
                            items: const [
                              DropdownMenuItem(value: 'off', child: Text('Disabled')),
                              DropdownMenuItem(value: 'approved_contacts', child: Text('All Eligible Fans')),
                              DropdownMenuItem(value: 'subscribers_only', child: Text('Subscribers Only')),
                            ],
                            onChanged: (v) {
                              if (v != null) setState(() => _callPolicy = v);
                            },
                          ),
                          SwitchListTile(
                            value: _paidSendSubExempt,
                            onChanged: (v) => setState(() => _paidSendSubExempt = v),
                            title: const Text('Exempt Subscribers from Paid Send'),
                          ),
                          const SizedBox(height: 12),
                          FilledButton(
                            onPressed: _saveProfilePolicies,
                            child: const Text('Save Creator Policies'),
                          ),
                        ],
                      ),
                      ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _archivedStories.length,
                        itemBuilder: (context, i) {
                          final s = _archivedStories[i];
                          return ListTile(
                            title: Text(s['caption']?.toString() ?? s['public_id']?.toString() ?? 'Story'),
                            subtitle: Text(
                              '${s['access_mode']} • Views: ${s['views_count'] ?? 0}',
                            ),
                            trailing: IconButton(
                              icon: const Icon(Icons.delete_outline),
                              onPressed: () => _deleteStory(s['public_id'].toString()),
                            ),
                          );
                        },
                      ),
                    ],
                  ),
                ),
              ],
            ),
    );
  }
}

/// PRD Section 17: 1:1 Call History Screen (`GET /api/v1/calls`).
class CallHistoryScreen extends ConsumerStatefulWidget {
  const CallHistoryScreen({super.key});

  @override
  ConsumerState<CallHistoryScreen> createState() => _CallHistoryScreenState();
}

class _CallHistoryScreenState extends ConsumerState<CallHistoryScreen> {
  List<Map<String, dynamic>> _calls = const [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await ref.read(apiClientProvider).getJson('/calls');
      final list =
          ((res.data?['data'] as Map<String, dynamic>?)?['calls'] as List?) ??
              const [];
      setState(() {
        _calls = list.whereType<Map<String, dynamic>>().toList();
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('1:1 Call History')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _calls.isEmpty
              ? const Center(child: Text('No recent audio or video calls.'))
              : ListView.builder(
                  itemCount: _calls.length,
                  itemBuilder: (ctx, i) {
                    final c = _calls[i];
                    final isVideo = c['call_type'] == 'video';
                    return ListTile(
                      leading: Icon(isVideo ? Icons.videocam : Icons.call),
                      title: Text(
                        '${(c['call_type'] ?? 'audio').toString().toUpperCase()} • ${c['status']}',
                      ),
                      subtitle: Text(
                        (c['started_at_utc'] ?? c['created_at_utc'])?.toString() ?? '',
                      ),
                    );
                  },
                ),
    );
  }
}
