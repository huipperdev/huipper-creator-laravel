import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../bootstrap/bootstrap_service.dart';
import '../account/account_settings_and_legal_screens.dart';
import '../commerce/commerce_models.dart';
import '../commerce/commerce_repository.dart';
import '../commerce/commerce_screens.dart';
import '../commerce/native_store_billing_service.dart';
import '../communication/chat_thread_screen.dart';
import '../communication/communication_models.dart';
import 'content_models.dart';
import 'content_repository.dart';
import 'feed_discover_views.dart';
import 'mobile_media_upload_service.dart';
import 'story_viewer_screen.dart';

/// Opens the full-screen story viewer for a story group and records views server-side.
void openStoryGroupViewer(BuildContext context, WidgetRef ref, StoryGroupModel group) {
  final unlocked = group.items.where((s) => s.isUnlocked).toList();
  if (unlocked.isEmpty) {
    final locked = group.items.isNotEmpty ? group.items.first : null;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(locked?.benefitExplanation ?? 'This story is locked.')),
    );
    return;
  }

  Navigator.of(context).push(
    MaterialPageRoute<void>(
      fullscreenDialog: true,
      builder: (_) => StoryViewerScreen(
        stories: [
          for (final s in unlocked)
            StorySlideItem(
              publicId: s.publicId,
              creatorUsername: group.creator.username,
              caption: s.caption ?? '',
              accessMode: s.accessMode,
              playbackUrl: s.playbackUrl,
              mediaKind: s.mediaKind,
            ),
        ],
        onStoryViewed: (id) {
          ref.read(contentRepositoryProvider).recordStoryView(id).catchError((_) {});
        },
        onStoryReply: (storyId, body) =>
            ref.read(contentRepositoryProvider).replyToStory(storyId, body),
      ),
    ),
  );
}

void openCreatorProfile(BuildContext context, String usernameOrPublicId) {
  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => CreatorProfileDetailScreen(usernameOrPublicId: usernameOrPublicId),
    ),
  );
}

void openPostDetail(BuildContext context, String postPublicId) {
  Navigator.of(context).push(
    MaterialPageRoute<void>(
      builder: (_) => PostDetailCommentsScreen(postPublicId: postPublicId),
    ),
  );
}

/// PRD Section 07 & 13: Native creator profile with follow, message, and INT-14 compliant plan cards.
class CreatorProfileDetailScreen extends ConsumerStatefulWidget {
  const CreatorProfileDetailScreen({super.key, required this.usernameOrPublicId});

  final String usernameOrPublicId;

  @override
  ConsumerState<CreatorProfileDetailScreen> createState() => _CreatorProfileDetailScreenState();
}

class _CreatorProfileDetailScreenState extends ConsumerState<CreatorProfileDetailScreen> {
  Map<String, dynamic>? _creator;
  List<FeedPost> _posts = const [];
  List<CreatorPlanOption> _plans = const [];
  bool _loading = true;
  bool _following = false;
  bool _opening = false;
  String? _error;

  String get _store =>
      defaultTargetPlatform == TargetPlatform.iOS ? 'apple_app_store' : 'google_play';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = ref.read(apiClientProvider);
      final res = await api.getJson('/creators/${widget.usernameOrPublicId}');
      final data = (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      final creator = (data['creator'] as Map<String, dynamic>?) ?? const {};
      final viewerState = (creator['viewer_state'] as Map<String, dynamic>?) ?? const {};
      final posts = ((data['posts'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(FeedPost.fromJson)
          .toList();

      List<CreatorPlanOption> plans = const [];
      final publicId = creator['public_id']?.toString() ?? '';
      if (publicId.isNotEmpty) {
        try {
          plans = await ref.read(commerceRepositoryProvider).fetchCreatorPlans(publicId, store: _store);
        } catch (_) {
          plans = const [];
        }
      }

      if (!mounted) return;
      setState(() {
        _creator = creator;
        _posts = posts;
        _plans = plans;
        _following = viewerState['is_following'] == true;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  Future<void> _toggleFollow() async {
    final publicId = _creator?['public_id']?.toString() ?? '';
    if (publicId.isEmpty) return;
    final next = !_following;
    setState(() => _following = next);
    try {
      await ref.read(contentRepositoryProvider).setFollow(publicId, follow: next);
    } catch (_) {
      if (!mounted) return;
      setState(() => _following = !next);
    }
  }

  Future<void> _openMessage() async {
    final creator = _creator;
    if (creator == null || _opening) return;
    setState(() => _opening = true);
    try {
      final res = await ref.read(apiClientProvider).postJson(
        '/conversations',
        data: {'counterparty_public_id': creator['public_id']},
      );
      final data = (res['data'] as Map<String, dynamic>?) ?? const {};
      final convId = data['conversation_public_id']?.toString() ?? '';
      if (!mounted || convId.isEmpty) return;
      setState(() => _opening = false);
      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => ChatThreadScreen(
            conversation: ConversationSummary(
              publicId: convId,
              counterpartyUsername: creator['username']?.toString() ?? 'creator',
              counterpartyDisplayName: creator['display_name']?.toString() ?? 'Creator',
              unreadCount: 0,
              isLockedByModeration: false,
            ),
          ),
        ),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _opening = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Messaging unavailable: $e')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final creator = _creator;
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      appBar: AppBar(title: Text(creator == null ? 'Creator' : '@${creator['username']}')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null || creator == null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.person_off_outlined, size: 36),
                        const SizedBox(height: 12),
                        const Text('Creator profile is unavailable.'),
                        TextButton(onPressed: _load, child: const Text('Retry')),
                      ],
                    ),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      if ((creator['cover_url']?.toString() ?? '').isNotEmpty) ...[
                        ClipRRect(
                          borderRadius: BorderRadius.circular(14),
                          child: Image.network(
                            creator['cover_url'].toString(),
                            height: 140,
                            width: double.infinity,
                            fit: BoxFit.cover,
                            errorBuilder: (_, _, _) => const SizedBox.shrink(),
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
                      Row(
                        children: [
                          CircleAvatar(
                            radius: 32,
                            backgroundColor: scheme.primaryContainer,
                            foregroundColor: scheme.primary,
                            backgroundImage: (creator['avatar_url']?.toString() ?? '').isNotEmpty
                                ? NetworkImage(creator['avatar_url'].toString())
                                : null,
                            child: (creator['avatar_url']?.toString() ?? '').isEmpty
                                ? Text(
                                    (creator['display_name']?.toString() ?? 'C').isNotEmpty
                                        ? creator['display_name'].toString()[0].toUpperCase()
                                        : 'C',
                                    style: const TextStyle(fontSize: 24),
                                  )
                                : null,
                          ),
                          const SizedBox(width: 16),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Flexible(
                                      child: Text(
                                        creator['display_name']?.toString() ?? '',
                                        style: Theme.of(context)
                                            .textTheme
                                            .titleLarge
                                            ?.copyWith(fontWeight: FontWeight.bold),
                                      ),
                                    ),
                                    if (creator['is_verified_badge'] == true) ...[
                                      const SizedBox(width: 4),
                                      Icon(Icons.verified_outlined, size: 18, color: scheme.primary),
                                    ],
                                  ],
                                ),
                                Text(
                                  '${creator['followers_count'] ?? 0} followers • ${creator['posts_count'] ?? 0} posts',
                                  style: Theme.of(context).textTheme.bodySmall,
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                      if ((creator['headline']?.toString() ?? '').isNotEmpty) ...[
                        const SizedBox(height: 12),
                        Text(
                          creator['headline'].toString(),
                          style: const TextStyle(fontWeight: FontWeight.w600),
                        ),
                      ],
                      if ((creator['bio']?.toString() ?? '').isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(creator['bio'].toString()),
                      ],
                      if ((creator['location_label']?.toString() ?? '').isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Row(
                          children: [
                            const Icon(Icons.location_on_outlined, size: 14),
                            const SizedBox(width: 4),
                            Text(
                              creator['location_label'].toString(),
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                          ],
                        ),
                      ],
                      const SizedBox(height: 16),
                      Row(
                        children: [
                          Expanded(
                            child: FilledButton.tonal(
                              onPressed: _toggleFollow,
                              child: Text(_following ? 'Following' : 'Follow'),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: OutlinedButton.icon(
                              onPressed: _opening ? null : _openMessage,
                              icon: const Icon(Icons.chat_bubble_outline, size: 18),
                              label: const Text('Message'),
                            ),
                          ),
                          const SizedBox(width: 8),
                          PopupMenuButton<String>(
                            onSelected: (action) async {
                              final creatorId = creator['public_id']?.toString() ?? '';
                              if (creatorId.isEmpty) return;
                              if (action == 'mute') {
                                await ref.read(contentRepositoryProvider).muteUser(creatorId);
                              } else if (action == 'block') {
                                await ref.read(contentRepositoryProvider).blockUser(creatorId);
                              } else if (action == 'report') {
                                await showReportTargetDialog(
                                  context: context,
                                  ref: ref,
                                  targetType: 'creator_profile',
                                  targetPublicId: creatorId,
                                );
                              }
                            },
                            itemBuilder: (_) => const [
                              PopupMenuItem(value: 'mute', child: Text('Mute Creator')),
                              PopupMenuItem(value: 'block', child: Text('Block Creator')),
                              PopupMenuItem(value: 'report', child: Text('Report Creator')),
                            ],
                          ),
                        ],
                      ),
                      if (_plans.isNotEmpty) ...[
                        const SizedBox(height: 20),
                        Text('Subscription Plans', style: Theme.of(context).textTheme.titleMedium),
                        const SizedBox(height: 8),
                        for (final plan in _plans)
                          NativePlanOptionCard(
                            plan: plan,
                            onPurchase: () async {
                              final outcome = await ref
                                  .read(nativeStoreBillingServiceProvider)
                                  .purchaseSubscriptionPlan(plan);
                              if (!context.mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(content: Text(outcome.message)),
                              );
                              if (outcome.success) await _load();
                            },
                          ),
                      ],
                      const SizedBox(height: 20),
                      Text('Posts', style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(height: 8),
                      if (_posts.isEmpty)
                        const Card(
                          child: Padding(
                            padding: EdgeInsets.all(20),
                            child: Text('No published posts yet.'),
                          ),
                        )
                      else
                        for (final p in _posts) ...[
                          GestureDetector(
                            onTap: () => openPostDetail(context, p.publicId),
                            child: FeedPostCard(
                              post: p,
                              onToggleLike: () => ref
                                  .read(contentRepositoryProvider)
                                  .setLike(p.publicId, like: !p.liked)
                                  .then((_) => _load()),
                              onToggleBookmark: () => ref
                                  .read(contentRepositoryProvider)
                                  .setBookmark(p.publicId, bookmark: !p.bookmarked)
                                  .then((_) => _load()),
                              onUnlockPpv: () async {
                                final outcome = await ref
                                    .read(nativeStoreBillingServiceProvider)
                                    .purchasePpvPost(
                                      postPublicId: p.publicId,
                                      externalProductId: p.ppvExternalProductId,
                                    );
                                if (!context.mounted) return;
                                ScaffoldMessenger.of(context).showSnackBar(
                                  SnackBar(content: Text(outcome.message)),
                                );
                                if (outcome.success) await _load();
                              },
                              onReport: () => showReportTargetDialog(
                                    context: context,
                                    ref: ref,
                                    targetType: 'post',
                                    targetPublicId: p.publicId,
                                  ),
                            ),
                          ),
                          const SizedBox(height: 12),
                        ],
                    ],
                  ),
                ),
    );
  }
}

class _CommentItem {
  const _CommentItem({
    required this.publicId,
    required this.body,
    required this.authorUsername,
    required this.replies,
  });

  final String publicId;
  final String body;
  final String authorUsername;
  final List<_CommentItem> replies;

  factory _CommentItem.fromJson(Map<String, dynamic> json) {
    final author = (json['author'] as Map<String, dynamic>?) ?? const {};
    return _CommentItem(
      publicId: json['public_id']?.toString() ?? '',
      body: json['body']?.toString() ?? '',
      authorUsername: author['username']?.toString() ?? 'user',
      replies: ((json['replies'] as List?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(_CommentItem.fromJson)
          .toList(),
    );
  }
}

/// PRD Section 08: Post detail with strictly one-level comment replies.
class PostDetailCommentsScreen extends ConsumerStatefulWidget {
  const PostDetailCommentsScreen({super.key, required this.postPublicId});

  final String postPublicId;

  @override
  ConsumerState<PostDetailCommentsScreen> createState() => _PostDetailCommentsScreenState();
}

class _PostDetailCommentsScreenState extends ConsumerState<PostDetailCommentsScreen> {
  final _commentCtrl = TextEditingController();
  FeedPost? _post;
  List<_CommentItem> _comments = const [];
  String? _replyToPublicId;
  String? _replyToUsername;
  bool _loading = true;
  bool _posting = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _commentCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await ref.read(apiClientProvider).getJson('/posts/${widget.postPublicId}');
      final data = (res.data?['data'] as Map<String, dynamic>?) ?? const {};
      if (!mounted) return;
      setState(() {
        _post = FeedPost.fromJson((data['post'] as Map<String, dynamic>?) ?? const {});
        _comments = ((data['comments'] as List?) ?? const [])
            .whereType<Map<String, dynamic>>()
            .map(_CommentItem.fromJson)
            .toList();
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  Future<void> _toggleLike() async {
    final p = _post;
    if (p == null) return;
    final next = !p.liked;
    setState(() {
      _post = p.copyWith(liked: next, likesCount: next ? p.likesCount + 1 : (p.likesCount - 1).clamp(0, 1 << 30));
    });
    try {
      await ref.read(contentRepositoryProvider).setLike(p.publicId, like: next);
    } catch (_) {
      if (!mounted) return;
      setState(() => _post = p);
    }
  }

  Future<void> _submitComment() async {
    final body = _commentCtrl.text.trim();
    if (body.isEmpty || _posting) return;
    setState(() => _posting = true);
    try {
      await ref.read(apiClientProvider).postJson(
        '/posts/${widget.postPublicId}/comments',
        data: {
          'body': body,
          if (_replyToPublicId != null) 'parent_public_id': _replyToPublicId,
        },
      );
      _commentCtrl.clear();
      _replyToPublicId = null;
      _replyToUsername = null;
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Comment failed: $e')));
      }
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  Future<void> _deleteComment(String publicId) async {
    try {
      await ref.read(apiClientProvider).deleteJson('/comments/$publicId');
      await _load();
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('You can only remove your own comments.')),
        );
      }
    }
  }

  Future<void> _editComment(_CommentItem c) async {
    final editCtrl = TextEditingController(text: c.body);
    final save = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Edit Comment'),
        content: TextField(controller: editCtrl, maxLines: 3),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Save')),
        ],
      ),
    );
    if (save == true && editCtrl.text.trim().isNotEmpty && mounted) {
      try {
        await ref.read(apiClientProvider).patchJson(
          '/comments/${c.publicId}',
          data: {'body': editCtrl.text.trim()},
        );
        await _load();
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Edit failed: $e')));
        }
      }
    }
    editCtrl.dispose();
  }

  Widget _commentTile(_CommentItem c, {required bool isReply}) {
    return Padding(
      padding: EdgeInsets.only(left: isReply ? 32 : 0, bottom: 6),
      child: ListTile(
        dense: true,
        contentPadding: EdgeInsets.zero,
        title: Text('@${c.authorUsername}', style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text(c.body),
        trailing: Wrap(
          spacing: 0,
          children: [
            if (!isReply)
              TextButton(
                onPressed: () => setState(() {
                  _replyToPublicId = c.publicId;
                  _replyToUsername = c.authorUsername;
                }),
                child: const Text('Reply'),
              ),
            PopupMenuButton<String>(
              onSelected: (act) {
                if (act == 'edit') {
                  _editComment(c);
                } else if (act == 'delete') {
                  _deleteComment(c.publicId);
                } else if (act == 'report') {
                  showReportTargetDialog(
                    context: context,
                    ref: ref,
                    targetType: 'comment',
                    targetPublicId: c.publicId,
                  );
                }
              },
              itemBuilder: (_) => const [
                PopupMenuItem(value: 'edit', child: Text('Edit')),
                PopupMenuItem(value: 'delete', child: Text('Delete')),
                PopupMenuItem(value: 'report', child: Text('Report')),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final post = _post;
    return Scaffold(
      appBar: AppBar(title: const Text('Post')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : post == null
              ? const Center(child: Text('Post is unavailable.'))
              : Column(
                  children: [
                    Expanded(
                      child: ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          GestureDetector(
                            onTap: () => openCreatorProfile(context, post.creator.username),
                            child: FeedPostCard(
                              post: post,
                              onToggleLike: _toggleLike,
                              onToggleBookmark: () async {
                                final next = !post.bookmarked;
                                setState(() => _post = post.copyWith(bookmarked: next));
                                await ref
                                    .read(contentRepositoryProvider)
                                    .setBookmark(post.publicId, bookmark: next)
                                    .catchError((_) {});
                              },
                              onUnlockPpv: () async {
                                final outcome = await ref
                                    .read(nativeStoreBillingServiceProvider)
                                    .purchasePpvPost(
                                      postPublicId: post.publicId,
                                      externalProductId: post.ppvExternalProductId,
                                    );
                                if (!context.mounted) return;
                                ScaffoldMessenger.of(context).showSnackBar(
                                  SnackBar(content: Text(outcome.message)),
                                );
                                if (outcome.success) await _load();
                              },
                              onReport: () => showReportTargetDialog(
                                context: context,
                                ref: ref,
                                targetType: 'post',
                                targetPublicId: post.publicId,
                              ),
                            ),
                          ),
                          const SizedBox(height: 12),
                          Text(
                            'Comments (${_comments.length})',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          if (!post.isUnlocked)
                            const Padding(
                              padding: EdgeInsets.only(top: 8),
                              child: Text('Unlock this post to view and add comments.'),
                            ),
                          for (final c in _comments) ...[
                            _commentTile(c, isReply: false),
                            for (final r in c.replies) _commentTile(r, isReply: true),
                          ],
                        ],
                      ),
                    ),
                    if (post.isUnlocked)
                      SafeArea(
                        top: false,
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(12, 4, 12, 12),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (_replyToUsername != null)
                                Row(
                                  children: [
                                    Expanded(child: Text('Replying to @$_replyToUsername')),
                                    IconButton(
                                      icon: const Icon(Icons.close, size: 18),
                                      onPressed: () => setState(() {
                                        _replyToPublicId = null;
                                        _replyToUsername = null;
                                      }),
                                    ),
                                  ],
                                ),
                              Row(
                                children: [
                                  Expanded(
                                    child: TextField(
                                      controller: _commentCtrl,
                                      maxLength: 1000,
                                      decoration: const InputDecoration(
                                        hintText: 'Add a comment...',
                                        counterText: '',
                                      ),
                                    ),
                                  ),
                                  IconButton(
                                    onPressed: _posting ? null : _submitComment,
                                    icon: const Icon(Icons.send),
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

/// PRD Section 08: Saved posts library (bookmarking never grants entitlement).
class BookmarksScreen extends ConsumerStatefulWidget {
  const BookmarksScreen({super.key});

  @override
  ConsumerState<BookmarksScreen> createState() => _BookmarksScreenState();
}

class _BookmarksScreenState extends ConsumerState<BookmarksScreen> {
  List<FeedPost> _posts = const [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final list = await ref.read(contentRepositoryProvider).fetchBookmarks();
      if (!mounted) return;
      setState(() {
        _posts = list;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Saved Posts')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: _posts.isEmpty
                  ? ListView(
                      children: const [
                        Padding(
                          padding: EdgeInsets.all(32),
                          child: Center(child: Text('No saved posts yet.')),
                        ),
                      ],
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: _posts.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 12),
                      itemBuilder: (ctx, i) {
                        final p = _posts[i];
                        return GestureDetector(
                          onTap: () => openPostDetail(context, p.publicId),
                          child: FeedPostCard(
                            post: p,
                            onToggleLike: () async {
                              await ref
                                  .read(contentRepositoryProvider)
                                  .setLike(p.publicId, like: !p.liked)
                                  .catchError((_) {});
                              await _load();
                            },
                            onToggleBookmark: () async {
                              await ref
                                  .read(contentRepositoryProvider)
                                  .setBookmark(p.publicId, bookmark: false)
                                  .catchError((_) {});
                              await _load();
                            },
                            onUnlockPpv: () async {
                              final outcome = await ref
                                  .read(nativeStoreBillingServiceProvider)
                                  .purchasePpvPost(
                                    postPublicId: p.publicId,
                                    externalProductId: p.ppvExternalProductId,
                                  );
                              if (!context.mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(content: Text(outcome.message)),
                              );
                              if (outcome.success) await _load();
                            },
                            onReport: () => ref.read(contentRepositoryProvider).submitReport(
                                  targetType: 'post',
                                  targetPublicId: p.publicId,
                                  reasonCode: 'policy_violation',
                                ),
                          ),
                        );
                      },
                    ),
            ),
    );
  }
}

/// PRD Section 06: Native creator application form (reviewed by web admins).
class CreatorApplyScreen extends ConsumerStatefulWidget {
  const CreatorApplyScreen({super.key});

  @override
  ConsumerState<CreatorApplyScreen> createState() => _CreatorApplyScreenState();
}

class _CreatorApplyScreenState extends ConsumerState<CreatorApplyScreen> {
  final _displayNameCtrl = TextEditingController();
  final _usernameCtrl = TextEditingController();
  final _bioCtrl = TextEditingController();
  final _countryCtrl = TextEditingController(text: 'US');
  bool _termsAccepted = false;
  bool _rulesAccepted = false;
  bool _submitting = false;
  bool _uploadingKyc = false;
  String? _kycMediaId;
  String? _status;

  Future<void> _uploadKycDoc() async {
    setState(() => _uploadingKyc = true);
    try {
      final id = await ref
          .read(mobileMediaUploadServiceProvider)
          .pickAndUploadImage(purpose: 'verification_doc');
      if (mounted) {
        setState(() {
          _uploadingKyc = false;
          if (id != null && id.isNotEmpty) {
            _kycMediaId = id;
            _status = 'KYC evidence uploaded ($id).';
          }
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _uploadingKyc = false;
          _status = 'KYC upload failed: $e';
        });
      }
    }
  }

  @override
  void dispose() {
    _displayNameCtrl.dispose();
    _usernameCtrl.dispose();
    _bioCtrl.dispose();
    _countryCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_submitting || !_termsAccepted || !_rulesAccepted) return;
    setState(() {
      _submitting = true;
      _status = null;
    });
    try {
      await ref.read(apiClientProvider).postJson(
        '/creators/apply',
        data: {
          'requested_display_name': _displayNameCtrl.text.trim(),
          'requested_username': _usernameCtrl.text.trim(),
          'bio': _bioCtrl.text.trim(),
          'country_code': _countryCtrl.text.trim().toUpperCase(),
          if (_kycMediaId != null)
            'verification_evidence_media_public_id': _kycMediaId,
          'creator_terms_accepted': true,
          'community_rules_accepted': true,
        },
      );
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _status = 'Application submitted for admin review.';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _status = 'Submission failed: $e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Become a Creator')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          TextField(
            controller: _displayNameCtrl,
            decoration: const InputDecoration(labelText: 'Creator display name *'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _usernameCtrl,
            decoration: const InputDecoration(labelText: 'Requested @username *'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _bioCtrl,
            maxLines: 4,
            decoration: const InputDecoration(labelText: 'Creator bio (min 20 chars) *'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _countryCtrl,
            maxLength: 2,
            decoration: const InputDecoration(labelText: 'Country code (ISO-2) *'),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _uploadingKyc ? null : _uploadKycDoc,
            icon: const Icon(Icons.verified_user_outlined, size: 18),
            label: Text(
              _kycMediaId != null
                  ? 'KYC Document Attached'
                  : _uploadingKyc
                      ? 'Uploading KYC Document...'
                      : 'Attach KYC Verification Document (Optional)',
            ),
          ),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: _termsAccepted,
            onChanged: (v) => setState(() => _termsAccepted = v ?? false),
            title: const Text('I accept the Creator Terms'),
          ),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: _rulesAccepted,
            onChanged: (v) => setState(() => _rulesAccepted = v ?? false),
            title: const Text('I agree to the Community Rules'),
          ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: (_submitting || !_termsAccepted || !_rulesAccepted) ? null : _submit,
            child: Text(_submitting ? 'Submitting...' : 'Submit Application'),
          ),
          if (_status != null) ...[
            const SizedBox(height: 12),
            Text(_status!),
          ],
        ],
      ),
    );
  }
}
