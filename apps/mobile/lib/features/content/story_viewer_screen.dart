import 'dart:async';
import 'package:flutter/material.dart';

class StorySlideItem {
  const StorySlideItem({
    required this.publicId,
    required this.creatorUsername,
    required this.caption,
    required this.accessMode,
  });

  final String publicId;
  final String creatorUsername;
  final String caption;
  final String accessMode;
}

/// PRD Section 11 (STORY-01..03): Interactive Story Viewer with progress bars,
/// tap forward/back, press-and-hold pause, and swipe-down dismiss.
class StoryViewerScreen extends StatefulWidget {
  const StoryViewerScreen({
    super.key,
    required this.stories,
    this.initialIndex = 0,
    this.onStoryViewed,
  });

  final List<StorySlideItem> stories;
  final int initialIndex;
  final ValueChanged<String>? onStoryViewed;

  @override
  State<StoryViewerScreen> createState() => _StoryViewerScreenState();
}

class _StoryViewerScreenState extends State<StoryViewerScreen> {
  late int _currentIndex;
  double _progress = 0;
  bool _paused = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _currentIndex = widget.initialIndex.clamp(0, widget.stories.length - 1);
    _notifyViewed();
    _startProgressTimer();
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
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
    } else {
      setState(() => _progress = 0);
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
                      child: Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              Icons.auto_stories_outlined,
                              size: 48,
                              color: scheme.primary,
                            ),
                            const SizedBox(height: 16),
                            Text(
                              story.caption,
                              textAlign: TextAlign.center,
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                            if (_paused) ...[
                              const SizedBox(height: 12),
                              const Chip(label: Text('Paused')),
                            ],
                          ],
                        ),
                      ),
                    ),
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
