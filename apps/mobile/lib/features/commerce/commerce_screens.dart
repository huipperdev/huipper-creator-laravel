import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'commerce_models.dart';
import 'commerce_repository.dart';

/// PRD Section 13 & INT-14:
/// Never shows a misleading purchase button or web-checkout bypass when native store catalog mapping is not ready.
class NativePlanOptionCard extends StatelessWidget {
  const NativePlanOptionCard({
    super.key,
    required this.plan,
    required this.onPurchase,
  });

  final CreatorPlanOption plan;
  final VoidCallback onPurchase;

  @override
  Widget build(BuildContext context) {
    final canBuy = plan.canPurchaseInNativeApp;
    final displayPrice =
        plan.nativeCatalog?.storefrontPriceFormatted ?? plan.priceFormatted;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  '${plan.interval.toUpperCase()} SUBSCRIPTION',
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
                Text(
                  '$displayPrice / ${plan.interval}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Text(plan.benefitDescription),
            const SizedBox(height: 12),
            if (canBuy)
              FilledButton(
                onPressed: onPurchase,
                child: Text('Subscribe $displayPrice/${plan.interval}'),
              )
            else
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: Theme.of(context).colorScheme.outline),
                ),
                child: Text(
                  'In-app purchase unavailable (store catalog status: ${plan.nativeCatalog?.readinessState ?? 'inactive'}). Existing verified purchases remain active.',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class FanSubscriptionsView extends ConsumerStatefulWidget {
  const FanSubscriptionsView({super.key});

  @override
  ConsumerState<FanSubscriptionsView> createState() => _FanSubscriptionsViewState();
}

class _FanSubscriptionsViewState extends ConsumerState<FanSubscriptionsView> {
  List<FanSubscriptionItem> _subs = const [];
  bool _loading = true;
  String? _statusMessage;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final list = await ref.read(commerceRepositoryProvider).fetchSubscriptions();
      if (!mounted) return;
      setState(() {
        _subs = list;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  Future<void> _restore() async {
    try {
      final count = await ref.read(commerceRepositoryProvider).restorePurchases(
        store: 'google_play',
        transactions: const [],
      );
      if (!mounted) return;
      setState(() => _statusMessage = 'Restore check complete ($count reconciled).');
      await _load();
    } catch (e) {
      if (!mounted) return;
      setState(() => _statusMessage = 'Restore error: $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: ListTile(
              leading: const Icon(Icons.restore_outlined),
              title: const Text('Restore Store Purchases'),
              subtitle: const Text('Reconcile verified App Store / Google Play purchases'),
              trailing: OutlinedButton(
                onPressed: _restore,
                child: const Text('Restore'),
              ),
            ),
          ),
          if (_statusMessage != null) ...[
            const SizedBox(height: 8),
            Text(_statusMessage!, style: Theme.of(context).textTheme.bodySmall),
          ],
          const SizedBox(height: 16),
          if (_subs.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text(
                  'No active creator subscriptions yet.',
                  textAlign: TextAlign.center,
                ),
              ),
            )
          else
            for (final s in _subs)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Card(
                  child: ListTile(
                    title: Text('${s.creatorDisplayName} (@${s.creatorUsername})'),
                    subtitle: Text('${s.priceFormatted}/${s.interval} • ${s.status}'),
                    trailing: s.status == 'active' && !s.cancelAtPeriodEnd
                        ? TextButton(
                            onPressed: () async {
                              await ref
                                  .read(commerceRepositoryProvider)
                                  .cancelSubscription(s.publicId);
                              await _load();
                            },
                            child: const Text('Cancel'),
                          )
                        : null,
                  ),
                ),
              ),
        ],
      ),
    );
  }
}
