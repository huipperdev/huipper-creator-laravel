import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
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
  });

  final FeedPost post;
  final VoidCallback onToggleLike;
  final VoidCallback onToggleBookmark;
  final VoidCallback onReport;
  final VoidCallback? onOpenCreator;
  final VoidCallback? onOpenComments;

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
                      child: Image.network(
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
                onReport: () => ref.read(contentRepositoryProvider).submitReport(
                      targetType: 'post',
                      targetPublicId: _posts[i].publicId,
                      reasonCode: 'policy_violation',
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
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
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
          .discoverCreators(query: _searchCtrl.text);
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
          padding: const EdgeInsets.all(16),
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
  String _accessMode = 'public_free';
  bool _submitting = false;
  bool _uploading = false;
  String? _attachedMediaId;
  String? _statusMessage;

  @override
  void dispose() {
    _captionCtrl.dispose();
    _teaserCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickMedia({required bool isVideo}) async {
    if (_uploading) return;
    setState(() {
      _uploading = true;
      _statusMessage = null;
    });
    try {
      final uploader = ref.read(mobileMediaUploadServiceProvider);
      final id = isVideo
          ? await uploader.pickAndUploadVideo(purpose: 'post_video')
          : await uploader.pickAndUploadImage(purpose: 'post_image');
      if (!mounted) return;
      setState(() {
        _uploading = false;
        if (id != null && id.isNotEmpty) {
          _attachedMediaId = id;
          _statusMessage = 'Media uploaded ($id). Ready to publish.';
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
      await ref.read(contentRepositoryProvider).publishTextPost(
            caption: _captionCtrl.text,
            accessMode: _accessMode,
            teaserText: _teaserCtrl.text,
            ppvPriceMinor: _accessMode == 'ppv' ? 500 : null,
            mediaPublicIds: _attachedMediaId != null ? [_attachedMediaId!] : null,
          );
      _captionCtrl.clear();
      _teaserCtrl.clear();
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _attachedMediaId = null;
        _statusMessage = 'Post published successfully.';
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
    if (_submitting || _attachedMediaId == null) return;
    setState(() {
      _submitting = true;
      _statusMessage = null;
    });
    try {
      await ref.read(contentRepositoryProvider).publishStory(
            mediaPublicId: _attachedMediaId!,
            accessMode: _accessMode == 'ppv' ? 'subscribers' : _accessMode,
            caption: _captionCtrl.text,
          );
      _captionCtrl.clear();
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _attachedMediaId = null;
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
                    DropdownMenuItem(value: 'ppv', child: Text('Pay-Per-View (\$5.00)')),
                  ],
                  onChanged: (v) => setState(() => _accessMode = v ?? 'public_free'),
                ),
                if (_accessMode != 'public_free') ...[
                  const SizedBox(height: 12),
                  TextField(
                    controller: _teaserCtrl,
                    decoration: const InputDecoration(labelText: 'Public teaser label'),
                  ),
                ],
                const SizedBox(height: 12),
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
                    if (_attachedMediaId != null)
                      InputChip(
                        label: const Text('Media attached'),
                        onDeleted: () => setState(() => _attachedMediaId = null),
                      ),
                  ],
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton(
                        onPressed: _submitting ? null : _publish,
                        child: Text(_submitting ? 'Publishing...' : 'Publish Post'),
                      ),
                    ),
                    if (_attachedMediaId != null) ...[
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
