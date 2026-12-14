import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:video_player/video_player.dart';
import '../account/account_settings_and_legal_screens.dart';
import '../commerce/native_store_billing_service.dart';
import 'content_models.dart';
import 'content_repository.dart';
import 'creator_and_post_detail_screens.dart';
import 'mobile_media_upload_service.dart';

class FeedPostCard extends StatelessWidget {
  const FeedPostCard({
    super.key,
    required this.post,
    required this.onToggleLike,
    required this.onToggleBookmark,
    required this.onReport,
    this.onOpenCreator,
    this.onOpenComments,
    this.onUnlockPpv,
  });

  final FeedPost post;
  final VoidCallback onToggleLike;
  final VoidCallback onToggleBookmark;
  final VoidCallback onReport;
  final VoidCallback? onOpenCreator;
  final VoidCallback? onOpenComments;
  final VoidCallback? onUnlockPpv;

  String _accessLabel() {
    switch (post.accessMode) {
      case 'followers_free':
        return 'Followers Free';
      case 'subscribers':
        return 'Subscribers';
      case 'ppv':
        return 'PPV ${post.ppvFormatted ?? ''}';
      default:
        return 'Public Free';
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            InkWell(
              onTap: onOpenCreator,
              child: Row(
              children: [
                CircleAvatar(
                  backgroundColor: scheme.primaryContainer,
                  foregroundColor: scheme.primary,
                  child: Text(
                    post.creator.displayName.isNotEmpty
                        ? post.creator.displayName[0].toUpperCase()
                        : 'C',
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              post.creator.displayName,
                              style: const TextStyle(fontWeight: FontWeight.w600),
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          if (post.creator.isVerifiedBadge) ...[
                            const SizedBox(width: 4),
                            Icon(Icons.verified_outlined, size: 16, color: scheme.primary),
                          ],
                        ],
                      ),
                      Text(
                        '@${post.creator.username}',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
                Chip(label: Text(_accessLabel())),
              ],
            ),
            ),
            const SizedBox(height: 12),
            if (post.isUnlocked) ...[
              if (post.caption != null && post.caption!.isNotEmpty)
                Text(post.caption!, style: Theme.of(context).textTheme.bodyMedium),
              if (post.media.isNotEmpty) ...[
                const SizedBox(height: 12),
                for (final m in post.media)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(12),
                      child: m.mediaKind == 'video'
                          ? _InlineFeedVideoPlayer(url: m.playbackUrl)
                          : Image.network(
                              m.playbackUrl,
                              fit: BoxFit.cover,
                              errorBuilder: (_, _, _) => const ListTile(
                                leading: Icon(Icons.broken_image_outlined),
                                title: Text('Media preview unavailable'),
                              ),
                            ),
                    ),
                  ),
              ],
            ] else ...[
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: scheme.outline),
                ),
                child: Column(
                  children: [
                    Icon(Icons.lock_outline, color: scheme.primary),
                    const SizedBox(height: 8),
                    Text(
                      post.teaserText ?? 'Locked creator content',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 4),
                    Text(
                      post.lockReason ?? 'Access required',
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    if (post.accessMode == 'ppv' && onUnlockPpv != null) ...[
                      const SizedBox(height: 10),
                      ActionChip(
                        onPressed: onUnlockPpv,
                        avatar: const Icon(Icons.lock_open_outlined, size: 16),
                        label: Text(
                          'Unlock ${post.ppvFormatted ?? 'PPV'}',
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
            const Divider(height: 24),
            Row(
              children: [
                TextButton.icon(
                  onPressed: onToggleLike,
                  icon: Icon(
                    post.liked ? Icons.favorite : Icons.favorite_border,
                    size: 18,
                  ),
                  label: Text('${post.likesCount}'),
                ),
                const SizedBox(width: 8),
                TextButton.icon(
                  onPressed: onToggleBookmark,
                  icon: Icon(
                    post.bookmarked ? Icons.bookmark : Icons.bookmark_border,
                    size: 18,
                  ),
                  label: const Text('Save'),
                ),
                if (onOpenComments != null)
                  TextButton.icon(
                    onPressed: onOpenComments,
                    icon: const Icon(Icons.mode_comment_outlined, size: 18),
                    label: Text('${post.commentsCount}'),
                  ),
                const Spacer(),
                IconButton(
                  tooltip: 'Report post',
                  onPressed: onReport,
                  icon: const Icon(Icons.flag_outlined, size: 18),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class FollowingFeedView extends ConsumerStatefulWidget {
  const FollowingFeedView({super.key, required this.onRefreshBootstrap});

  final Future<void> Function() onRefreshBootstrap;

  @override
  ConsumerState<FollowingFeedView> createState() => _FollowingFeedViewState();
}

class _FollowingFeedViewState extends ConsumerState<FollowingFeedView> {
  List<FeedPost> _posts = const [];
  List<StoryGroupModel> _stories = const [];
  String? _nextCursor;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadFeed();
  }

  Future<void> _loadFeed({bool append = false}) async {
    if (!append) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final repo = ref.read(contentRepositoryProvider);
      final page = await repo.fetchFeed(cursor: append ? _nextCursor : null);
      if (!mounted) return;
      setState(() {
        _posts = append ? [..._posts, ...page.posts] : page.posts;
        if (!append) _stories = page.storyGroups;
        _nextCursor = page.nextCursor;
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

  Future<void> _toggleLike(int index) async {
    final original = _posts[index];
    final nextLiked = !original.liked;
    setState(() {
      _posts = List<FeedPost>.from(_posts)
        ..[index] = original.copyWith(
          liked: nextLiked,
          likesCount: nextLiked ? original.likesCount + 1 : (original.likesCount - 1).clamp(0, 1 << 30),
        );
    });
    try {
      await ref.read(contentRepositoryProvider).setLike(original.publicId, like: nextLiked);
    } catch (_) {
      // PRD Section 04: Optimistic reactions roll back cleanly on failure
      if (!mounted) return;
      setState(() {
        _posts = List<FeedPost>.from(_posts)..[index] = original;
      });
    }
  }

  Future<void> _toggleBookmark(int index) async {
    final original = _posts[index];
    final next = !original.bookmarked;
    setState(() {
      _posts = List<FeedPost>.from(_posts)..[index] = original.copyWith(bookmarked: next);
    });
    try {
      await ref.read(contentRepositoryProvider).setBookmark(original.publicId, bookmark: next);
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _posts = List<FeedPost>.from(_posts)..[index] = original;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    return RefreshIndicator(
      onRefresh: () async {
        await widget.onRefreshBootstrap();
        await _loadFeed();
      },
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_stories.isNotEmpty) ...[
            SizedBox(
              height: 88,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                itemCount: _stories.length,
                separatorBuilder: (_, _) => const SizedBox(width: 12),
                itemBuilder: (ctx, i) {
                  final group = _stories[i];
                  return InkWell(
                    onTap: () => openStoryGroupViewer(context, ref, group),
                    child: Column(
                      children: [
                        CircleAvatar(
                          radius: 26,
                          backgroundColor: Theme.of(context).colorScheme.primary,
                          foregroundColor: Theme.of(context).colorScheme.onPrimary,
                          child: Text(group.creator.displayName[0].toUpperCase()),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          '@${group.creator.username}',
                          style: const TextStyle(fontSize: 11),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
            const SizedBox(height: 12),
          ],
          if (_error != null)
            Card(
              child: ListTile(
                leading: Icon(Icons.wifi_off_outlined, color: Theme.of(context).colorScheme.error),
                title: const Text('Could not refresh feed'),
                subtitle: Text(_error!),
                trailing: TextButton(onPressed: _loadFeed, child: const Text('Retry')),
              ),
            )
          else if (_posts.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(28),
                child: Column(
                  children: [
                    Icon(Icons.dynamic_feed_outlined, size: 36),
                    SizedBox(height: 12),
                    Text(
                      'No posts in your Following feed yet',
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    SizedBox(height: 4),
                    Text(
                      'Visit Discover to follow creators for free updates.',
                      textAlign: TextAlign.center,
                    ),
                  ],
                ),
              ),
            )
          else ...[
            for (var i = 0; i < _posts.length; i++) ...[
              FeedPostCard(
                post: _posts[i],
                onToggleLike: () => _toggleLike(i),
                onToggleBookmark: () => _toggleBookmark(i),
                onOpenCreator: () => openCreatorProfile(context, _posts[i].creator.username),
                onOpenComments: () => openPostDetail(context, _posts[i].publicId),
                onUnlockPpv: () async {
                  final outcome = await ref
                      .read(nativeStoreBillingServiceProvider)
                      .purchasePpvPost(
                        postPublicId: _posts[i].publicId,
                        externalProductId: _posts[i].ppvExternalProductId,
                      );
                  if (!context.mounted) return;
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(outcome.message)),
                  );
                  if (outcome.success) await _loadFeed();
                },
                onReport: () => showReportTargetDialog(
                  context: context,
                  ref: ref,
                  targetType: 'post',
                  targetPublicId: _posts[i].publicId,
                ),
              ),
              const SizedBox(height: 12),
            ],
            if (_nextCursor != null)
              OutlinedButton(
                onPressed: () => _loadFeed(append: true),
                child: const Text('Load Older Posts'),
              ),
          ],
        ],
      ),
    );
  }
}

class DiscoverCreatorsView extends ConsumerStatefulWidget {
  const DiscoverCreatorsView({super.key});

  @override
  ConsumerState<DiscoverCreatorsView> createState() => _DiscoverCreatorsViewState();
}

class _DiscoverCreatorsViewState extends ConsumerState<DiscoverCreatorsView> {
  final _searchCtrl = TextEditingController();
  List<DiscoverCreatorModel> _creators = const [];
  List<Map<String, dynamic>> _categories = const [];
  String? _selectedCategory;
  String? _selectedProfileMode;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadCategories();
    _load();
  }

  Future<void> _loadCategories() async {
    try {
      final cats = await ref.read(contentRepositoryProvider).fetchCategories();
      if (mounted) setState(() => _categories = cats);
    } catch (_) {}
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final list = await ref
          .read(contentRepositoryProvider)
          .discoverCreators(
            query: _searchCtrl.text,
            category: _selectedCategory,
            profileMode: _selectedProfileMode,
          );
      if (!mounted) return;
      setState(() {
        _creators = list;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  Future<void> _toggleFollow(int idx) async {
    final original = _creators[idx];
    final next = !original.isFollowing;
    setState(() {
      _creators = List<DiscoverCreatorModel>.from(_creators)
        ..[idx] = original.copyWith(
          isFollowing: next,
          followersCount: next ? original.followersCount + 1 : (original.followersCount - 1).clamp(0, 1 << 30),
        );
    });
    try {
      await ref.read(contentRepositoryProvider).setFollow(original.publicId, follow: next);
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _creators = List<DiscoverCreatorModel>.from(_creators)..[idx] = original;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchCtrl,
                  decoration: const InputDecoration(
                    hintText: 'Search creators or @username',
                    prefixIcon: Icon(Icons.search),
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 8),
              FilledButton(onPressed: _load, child: const Text('Go')),
            ],
          ),
        ),
        SizedBox(
          height: 44,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: const Text('All'),
                  selected: _selectedProfileMode == null && _selectedCategory == null,
                  onSelected: (_) {
                    setState(() {
                      _selectedProfileMode = null;
                      _selectedCategory = null;
                    });
                    _load();
                  },
                ),
              ),
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: const Text('Subscription'),
                  selected: _selectedProfileMode == 'subscription',
                  onSelected: (sel) {
                    setState(() => _selectedProfileMode = sel ? 'subscription' : null);
                    _load();
                  },
                ),
              ),
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: const Text('Free'),
                  selected: _selectedProfileMode == 'free',
                  onSelected: (sel) {
                    setState(() => _selectedProfileMode = sel ? 'free' : null);
                    _load();
                  },
                ),
              ),
              for (final cat in _categories)
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text((cat['name'] ?? '').toString()),
                    selected: _selectedCategory == cat['slug']?.toString(),
                    onSelected: (sel) {
                      setState(() => _selectedCategory = sel ? cat['slug']?.toString() : null);
                      _load();
                    },
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : ListView.separated(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  itemCount: _creators.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (ctx, i) {
                    final c = _creators[i];
                    return Card(
                      child: ListTile(
                        onTap: () => openCreatorProfile(context, c.username),
                        leading: CircleAvatar(
                          child: Text(c.displayName.isNotEmpty ? c.displayName[0].toUpperCase() : 'C'),
                        ),
                        title: Text(c.displayName),
                        subtitle: Text('@${c.username} • ${c.followersCount} followers'),
                        trailing: FilledButton.tonal(
                          onPressed: () => _toggleFollow(i),
                          child: Text(c.isFollowing ? 'Following' : 'Follow'),
                        ),
                      ),
                    );
                  },
                ),
        ),
      ],
    );
  }
}

class CreatorComposerView extends ConsumerStatefulWidget {
  const CreatorComposerView({super.key});

  @override
  ConsumerState<CreatorComposerView> createState() => _CreatorComposerViewState();
}

class _CreatorComposerViewState extends ConsumerState<CreatorComposerView> {
  final _captionCtrl = TextEditingController();
  final _teaserCtrl = TextEditingController();
  final _ppvPriceCtrl = TextEditingController(text: '500');
  final _scheduleCtrl = TextEditingController();
  String _accessMode = 'public_free';
  String _publishAction = 'publish';
  bool _submitting = false;
  bool _uploading = false;
  double _uploadProgress = 0.0;
  final List<String> _attachedMediaIds = [];
  String? _statusMessage;

  @override
  void dispose() {
    _captionCtrl.dispose();
    _teaserCtrl.dispose();
    _ppvPriceCtrl.dispose();
    _scheduleCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickMedia({required bool isVideo}) async {
    if (_uploading) return;
    setState(() {
      _uploading = true;
      _uploadProgress = 0.0;
      _statusMessage = null;
    });
    try {
      final uploader = ref.read(mobileMediaUploadServiceProvider);
      final id = isVideo
          ? await uploader.pickAndUploadVideo(
              purpose: 'post_video',
              onProgress: (p) {
                if (mounted) setState(() => _uploadProgress = p);
              },
            )
          : await uploader.pickAndUploadImage(
              purpose: 'post_image',
              onProgress: (p) {
                if (mounted) setState(() => _uploadProgress = p);
              },
            );
      if (!mounted) return;
      setState(() {
        _uploading = false;
        if (id != null && id.isNotEmpty) {
          _attachedMediaIds.add(id);
          _statusMessage =
              'Uploaded media (${_attachedMediaIds.length} attached). Ready to publish.';
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _uploading = false;
        _statusMessage = 'Upload failed: $e';
      });
    }
  }

  Future<void> _publish() async {
    if (_submitting || _captionCtrl.text.trim().isEmpty) return;
    setState(() {
      _submitting = true;
      _statusMessage = null;
    });
    try {
      final parsedPpv = int.tryParse(_ppvPriceCtrl.text.trim()) ?? 500;
      await ref.read(contentRepositoryProvider).publishTextPost(
            caption: _captionCtrl.text,
            accessMode: _accessMode,
            teaserText: _teaserCtrl.text,
            ppvPriceMinor: _accessMode == 'ppv' ? parsedPpv : null,
            mediaPublicIds:
                _attachedMediaIds.isNotEmpty ? List.of(_attachedMediaIds) : null,
            publishAction: _publishAction,
            scheduledForUtc: _publishAction == 'schedule'
                ? _scheduleCtrl.text.trim()
                : null,
          );
      _captionCtrl.clear();
      _teaserCtrl.clear();
      _scheduleCtrl.clear();
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _attachedMediaIds.clear();
        _statusMessage = _publishAction == 'schedule'
            ? 'Post scheduled successfully (UTC).'
            : _publishAction == 'draft'
                ? 'Draft saved.'
                : 'Post published successfully.';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _statusMessage = 'Publish failed: $e';
      });
    }
  }

  Future<void> _publishStory() async {
    if (_submitting || _attachedMediaIds.isEmpty) return;
    setState(() {
      _submitting = true;
      _statusMessage = null;
    });
    try {
      await ref.read(contentRepositoryProvider).publishStory(
            mediaPublicId: _attachedMediaIds.first,
            accessMode: _accessMode == 'ppv' ? 'subscribers' : _accessMode,
            caption: _captionCtrl.text,
          );
      _captionCtrl.clear();
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _attachedMediaIds.clear();
        _statusMessage = '24h Story published successfully.';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _statusMessage = 'Story publish failed: $e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'Create New Post',
                  style: Theme.of(context)
                      .textTheme
                      .titleMedium
                      ?.copyWith(fontWeight: FontWeight.bold),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _captionCtrl,
                  maxLines: 4,
                  decoration: const InputDecoration(labelText: 'Post caption *'),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _accessMode,
                  decoration: const InputDecoration(labelText: 'Access mode'),
                  items: const [
                    DropdownMenuItem(value: 'public_free', child: Text('Public Free')),
                    DropdownMenuItem(value: 'followers_free', child: Text('Followers Free')),
                    DropdownMenuItem(value: 'subscribers', child: Text('Subscribers Only')),
                    DropdownMenuItem(value: 'ppv', child: Text('Pay-Per-View (Custom Price)')),
                  ],
                  onChanged: (v) => setState(() => _accessMode = v ?? 'public_free'),
                ),
                if (_accessMode == 'ppv') ...[
                  const SizedBox(height: 12),
                  TextField(
                    controller: _ppvPriceCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(
                      labelText: 'PPV Price (minor cents, e.g. 500 = \$5.00)',
                    ),
                  ),
                ],
                if (_accessMode != 'public_free') ...[
                  const SizedBox(height: 12),
                  TextField(
                    controller: _teaserCtrl,
                    decoration: const InputDecoration(labelText: 'Public teaser label'),
                  ),
                ],
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _publishAction,
                  decoration: const InputDecoration(labelText: 'Publish Action'),
                  items: const [
                    DropdownMenuItem(value: 'publish', child: Text('Publish Now')),
                    DropdownMenuItem(value: 'schedule', child: Text('Schedule (UTC)')),
                    DropdownMenuItem(value: 'draft', child: Text('Save as Draft')),
                  ],
                  onChanged: (v) => setState(() => _publishAction = v ?? 'publish'),
                ),
                if (_publishAction == 'schedule') ...[
                  const SizedBox(height: 12),
                  TextField(
                    controller: _scheduleCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Scheduled UTC (ISO-8601, e.g. 2026-12-20T18:00:00Z)',
                    ),
                  ),
                ],
                const SizedBox(height: 12),
                if (_uploading) ...[
                  LinearProgressIndicator(value: _uploadProgress > 0 ? _uploadProgress : null),
                  const SizedBox(height: 8),
                ],
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    OutlinedButton.icon(
                      onPressed: _uploading ? null : () => _pickMedia(isVideo: false),
                      icon: const Icon(Icons.photo_library_outlined, size: 18),
                      label: Text(_uploading ? 'Uploading...' : 'Attach Photo'),
                    ),
                    OutlinedButton.icon(
                      onPressed: _uploading ? null : () => _pickMedia(isVideo: true),
                      icon: const Icon(Icons.videocam_outlined, size: 18),
                      label: const Text('Attach Video'),
                    ),
                    for (final mid in _attachedMediaIds)
                      InputChip(
                        label: Text('Media ${mid.substring(mid.length > 6 ? mid.length - 6 : 0)}'),
                        onDeleted: () => setState(() => _attachedMediaIds.remove(mid)),
                      ),
                  ],
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton(
                        onPressed: _submitting ? null : _publish,
                        child: Text(_submitting ? 'Saving...' : 'Submit Post'),
                      ),
                    ),
                    if (_attachedMediaIds.isNotEmpty) ...[
                      const SizedBox(width: 8),
                      FilledButton.tonal(
                        onPressed: _submitting ? null : _publishStory,
                        child: const Text('Publish 24h Story'),
                      ),
                    ],
                  ],
                ),
                if (_statusMessage != null) ...[
                  const SizedBox(height: 12),
                  Text(_statusMessage!),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _InlineFeedVideoPlayer extends StatefulWidget {
  const _InlineFeedVideoPlayer({required this.url});

  final String url;

  @override
  State<_InlineFeedVideoPlayer> createState() => _InlineFeedVideoPlayerState();
}

class _InlineFeedVideoPlayerState extends State<_InlineFeedVideoPlayer> {
  VideoPlayerController? _controller;

  @override
  void initState() {
    super.initState();
    if (widget.url.isNotEmpty) {
      final ctrl = VideoPlayerController.networkUrl(Uri.parse(widget.url));
      _controller = ctrl;
      ctrl.initialize().then((_) {
        if (mounted) setState(() {});
      }).catchError((_) {});
    }
  }

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ctrl = _controller;
    if (ctrl == null || !ctrl.value.isInitialized) {
      return const ListTile(
        leading: Icon(Icons.play_circle_outline),
        title: Text('Video preview'),
      );
    }
    return Stack(
      alignment: Alignment.center,
      children: [
        AspectRatio(
          aspectRatio: ctrl.value.aspectRatio,
          child: VideoPlayer(ctrl),
        ),
        IconButton.filled(
          onPressed: () {
            setState(() {
              ctrl.value.isPlaying ? ctrl.pause() : ctrl.play();
            });
          },
          icon: Icon(ctrl.value.isPlaying ? Icons.pause : Icons.play_arrow),
        ),
      ],
    );
  }
}
