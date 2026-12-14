import 'dart:async';
import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';

class StorySlideItem {
  const StorySlideItem({
    required this.publicId,
    required this.creatorUsername,
    required this.caption,
    required this.accessMode,
    this.playbackUrl,
    this.mediaKind = 'image',
  });

  final String publicId;
  final String creatorUsername;
  final String caption;
  final String accessMode;
  final String? playbackUrl;
  final String mediaKind;
}

/// PRD Section 11 (STORY-01..03): Interactive Story Viewer with real image/video playback,
/// progress bars, tap forward/back, press-and-hold pause, swipe-down dismiss, and story DM reply.
class StoryViewerScreen extends StatefulWidget {
  const StoryViewerScreen({
    super.key,
    required this.stories,
    this.initialIndex = 0,
    this.onStoryViewed,
    this.onStoryReply,
  });

  final List<StorySlideItem> stories;
  final int initialIndex;
  final ValueChanged<String>? onStoryViewed;
  final Future<dynamic> Function(String storyPublicId, String body)? onStoryReply;

  @override
  State<StoryViewerScreen> createState() => _StoryViewerScreenState();
}

class _StoryViewerScreenState extends State<StoryViewerScreen> {
  late int _currentIndex;
  double _progress = 0;
  bool _paused = false;
  Timer? _timer;
  VideoPlayerController? _videoController;
  final _replyCtrl = TextEditingController();
  bool _sendingReply = false;

  @override
  void initState() {
    super.initState();
    _currentIndex = widget.initialIndex.clamp(0, widget.stories.length - 1);
    _notifyViewed();
    _initCurrentMedia();
    _startProgressTimer();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _videoController?.dispose();
    _replyCtrl.dispose();
    super.dispose();
  }

  void _initCurrentMedia() {
    _videoController?.dispose();
    _videoController = null;
    if (widget.stories.isEmpty) return;
    final story = widget.stories[_currentIndex];
    if (story.mediaKind == 'video' &&
        story.playbackUrl != null &&
        story.playbackUrl!.isNotEmpty) {
      final ctrl = VideoPlayerController.networkUrl(Uri.parse(story.playbackUrl!));
      _videoController = ctrl;
      ctrl.initialize().then((_) {
        if (!mounted || _videoController != ctrl) return;
        ctrl.setLooping(true);
        ctrl.play();
        setState(() {});
      }).catchError((_) {});
    }
  }

  void _notifyViewed() {
    if (widget.stories.isNotEmpty) {
      widget.onStoryViewed?.call(widget.stories[_currentIndex].publicId);
    }
  }

  void _startProgressTimer() {
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(milliseconds: 100), (_) {
      if (_paused || !mounted) return;
      setState(() {
        _progress += 0.02;
        if (_progress >= 1.0) {
          _nextStory();
        }
      });
    });
  }

  void _nextStory() {
    if (_currentIndex < widget.stories.length - 1) {
      setState(() {
        _currentIndex++;
        _progress = 0;
      });
      _notifyViewed();
      _initCurrentMedia();
    } else {
      Navigator.of(context).pop();
    }
  }

  void _prevStory() {
    if (_currentIndex > 0) {
      setState(() {
        _currentIndex--;
        _progress = 0;
      });
      _notifyViewed();
      _initCurrentMedia();
    } else {
      setState(() => _progress = 0);
    }
  }

  Future<void> _sendReply() async {
    final text = _replyCtrl.text.trim();
    if (text.isEmpty || widget.onStoryReply == null) return;
    setState(() {
      _paused = true;
      _sendingReply = true;
    });
    try {
      final res = await widget.onStoryReply!(widget.stories[_currentIndex].publicId, text);
      _replyCtrl.clear();
      final paymentRequired = res is Map && res['payment_required'] == true;
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              paymentRequired
                  ? 'Paid send required for this creator — continue in Messages.'
                  : 'Reply sent to creator DM.',
            ),
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() {
          _sendingReply = false;
          _paused = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final story = widget.stories[_currentIndex];

    return Scaffold(
      backgroundColor: scheme.surface,
      body: SafeArea(
        child: GestureDetector(
          onLongPressStart: (_) => setState(() => _paused = true),
          onLongPressEnd: (_) => setState(() => _paused = false),
          onVerticalDragEnd: (details) {
            if ((details.primaryVelocity ?? 0) > 250) {
              Navigator.of(context).pop();
            }
          },
          onTapUp: (details) {
            final width = MediaQuery.of(context).size.width;
            if (details.globalPosition.dx < width * 0.35) {
              _prevStory();
            } else {
              _nextStory();
            }
          },
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    for (var i = 0; i < widget.stories.length; i++)
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 2),
                          child: LinearProgressIndicator(
                            value: i < _currentIndex
                                ? 1.0
                                : i == _currentIndex
                                    ? _progress
                                    : 0.0,
                          ),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      '@${story.creatorUsername} • ${story.accessMode}',
                      style: Theme.of(context)
                          .textTheme
                          .titleSmall
                          ?.copyWith(fontWeight: FontWeight.bold),
                    ),
                    IconButton(
                      onPressed: () => Navigator.of(context).pop(),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
                Expanded(
                  child: Center(
                    child: Card(
                      clipBehavior: Clip.antiAlias,
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (story.mediaKind == 'video' &&
                              _videoController != null &&
                              _videoController!.value.isInitialized)
                            AspectRatio(
                              aspectRatio: _videoController!.value.aspectRatio,
                              child: VideoPlayer(_videoController!),
                            )
                          else if (story.playbackUrl != null &&
                              story.playbackUrl!.isNotEmpty)
                            ConstrainedBox(
                              constraints: const BoxConstraints(maxHeight: 360),
                              child: Image.network(
                                story.playbackUrl!,
                                fit: BoxFit.contain,
                                errorBuilder: (_, _, _) => Padding(
                                  padding: const EdgeInsets.all(24),
                                  child: Icon(
                                    Icons.auto_stories_outlined,
                                    size: 48,
                                    color: scheme.primary,
                                  ),
                                ),
                              ),
                            )
                          else
                            Padding(
                              padding: const EdgeInsets.all(24),
                              child: Icon(
                                Icons.auto_stories_outlined,
                                size: 48,
                                color: scheme.primary,
                              ),
                            ),
                          if (story.caption.isNotEmpty)
                            Padding(
                              padding: const EdgeInsets.all(16),
                              child: Text(
                                story.caption,
                                textAlign: TextAlign.center,
                                style: Theme.of(context).textTheme.titleMedium,
                              ),
                            ),
                          if (_paused)
                            const Padding(
                              padding: EdgeInsets.only(bottom: 12),
                              child: Chip(label: Text('Paused')),
                            ),
                        ],
                      ),
                    ),
                  ),
                ),
                if (widget.onStoryReply != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _replyCtrl,
                            onTap: () => setState(() => _paused = true),
                            onTapOutside: (_) {
                              FocusScope.of(context).unfocus();
                              if (!_sendingReply && mounted) {
                                setState(() => _paused = false);
                              }
                            },
                            decoration: InputDecoration(
                              hintText: 'Reply to @${story.creatorUsername}...',
                              isDense: true,
                              border: const OutlineInputBorder(),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        IconButton.filled(
                          onPressed: _sendingReply ? null : _sendReply,
                          icon: const Icon(Icons.send),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
