import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';

import '../core/airmius_external_url.dart';
import '../core/airmius_theme.dart';
import 'airmius_widgets.dart';

class AirmiusInlineVideo extends StatefulWidget {
  const AirmiusInlineVideo({
    super.key,
    required this.url,
    this.httpHeaders = const {},
    this.thumbnailUrl,
    this.height,
    this.borderRadius = 18,
    this.title,
    this.autoPlay = false,
    this.muted = false,
    this.onMutedChanged,
    this.onEnded,
  });

  final String url;
  final Map<String, String> httpHeaders;
  final String? thumbnailUrl;
  final double? height;
  final double borderRadius;
  final String? title;
  final bool autoPlay;
  final bool muted;
  final ValueChanged<bool>? onMutedChanged;
  final VoidCallback? onEnded;

  @override
  State<AirmiusInlineVideo> createState() => _AirmiusInlineVideoState();
}

class _AirmiusInlineVideoState extends State<AirmiusInlineVideo> {
  VideoPlayerController? _controller;
  late bool _muted;
  bool _ready = false;
  bool _failed = false;
  bool _endedNotified = false;

  @override
  void initState() {
    super.initState();
    _muted = widget.muted;
    final uri = safeExternalHttpUrl(widget.url, httpsOnly: false);
    if (uri == null) {
      _failed = true;
      return;
    }
    final controller = VideoPlayerController.networkUrl(
      uri,
      httpHeaders: widget.httpHeaders,
    );
    _controller = controller;
    controller.addListener(_handleVideoTick);
    controller
        .initialize()
        .then((_) async {
          if (!mounted) return;
          await controller.setVolume(_muted ? 0 : 1);
          if (widget.autoPlay) {
            await controller.play();
          }
          if (!mounted) return;
          setState(() => _ready = true);
        })
        .catchError((_) {
          if (!mounted) return;
          setState(() => _failed = true);
        });
  }

  @override
  void didUpdateWidget(covariant AirmiusInlineVideo oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.muted != widget.muted && _muted != widget.muted) {
      _muted = widget.muted;
      final controller = _controller;
      if (_ready && !_failed && controller != null) {
        controller.setVolume(_muted ? 0 : 1);
      }
    }
  }

  Future<void> _toggleMute() async {
    final controller = _controller;
    if (controller == null) return;
    final nextMuted = !_muted;
    await controller.setVolume(nextMuted ? 0 : 1);
    if (!mounted) return;
    setState(() => _muted = nextMuted);
    widget.onMutedChanged?.call(nextMuted);
  }

  void _handleVideoTick() {
    final controller = _controller;
    if (controller == null ||
        !_ready ||
        _failed ||
        _endedNotified ||
        widget.onEnded == null) {
      return;
    }

    final value = controller.value;
    final duration = value.duration;
    if (duration.inMilliseconds <= 0) return;

    final nearEnd =
        value.position.inMilliseconds >= duration.inMilliseconds - 250;
    if (nearEnd && !value.isPlaying) {
      _endedNotified = true;
      widget.onEnded?.call();
    }
  }

  @override
  void dispose() {
    final controller = _controller;
    controller?.removeListener(_handleVideoTick);
    controller?.dispose();
    super.dispose();
  }

  Future<void> _togglePlayback() async {
    final controller = _controller;
    if (controller == null) return;
    if (controller.value.isPlaying) {
      await controller.pause();
    } else {
      await controller.play();
    }
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller;
    final content = _ready && !_failed && controller != null
        ? AspectRatio(
            aspectRatio: controller.value.aspectRatio == 0
                ? 16 / 9
                : controller.value.aspectRatio,
            child: VideoPlayer(controller),
          )
        : _VideoPoster(
            thumbnailUrl: widget.thumbnailUrl,
            title: widget.title,
            failed: _failed,
          );

    return ClipRRect(
      borderRadius: BorderRadius.circular(widget.borderRadius),
      child: Container(
        height: widget.height ?? 320,
        color: Colors.black,
        child: Stack(
          fit: StackFit.expand,
          children: [
            if (_ready && !_failed && controller != null)
              Center(child: content)
            else
              Positioned.fill(child: content),
            if (!_ready && !_failed)
              const Center(
                child: SizedBox(
                  width: 28,
                  height: 28,
                  child: CircularProgressIndicator(
                    strokeWidth: 3,
                    color: Colors.white,
                  ),
                ),
              ),
            if (_ready && !_failed && controller != null)
              Positioned.fill(
                child: Material(
                  color: Colors.transparent,
                  child: InkWell(
                    onTap: _togglePlayback,
                    child: Center(
                      child: AnimatedOpacity(
                        opacity: controller.value.isPlaying ? 0 : 1,
                        duration: const Duration(milliseconds: 160),
                        child: const Icon(
                          Icons.play_circle_fill,
                          color: Colors.white,
                          size: 62,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            if (_ready && !_failed && controller != null)
              Positioned(
                left: 10,
                right: 10,
                bottom: 10,
                child: Row(
                  children: [
                    IconButton.filled(
                      onPressed: _togglePlayback,
                      icon: Icon(
                        controller.value.isPlaying
                            ? Icons.pause
                            : Icons.play_arrow,
                      ),
                      iconSize: 18,
                      style: IconButton.styleFrom(
                        backgroundColor: Colors.black.withValues(alpha: 0.58),
                        foregroundColor: Colors.white,
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton.filled(
                      onPressed: _toggleMute,
                      icon: Icon(
                        _muted
                            ? Icons.volume_off_outlined
                            : Icons.volume_up_outlined,
                      ),
                      iconSize: 18,
                      style: IconButton.styleFrom(
                        backgroundColor: Colors.black.withValues(alpha: 0.58),
                        foregroundColor: Colors.white,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: VideoProgressIndicator(
                        controller,
                        allowScrubbing: true,
                        colors: const VideoProgressColors(
                          playedColor: AirmiusColors.blue,
                          bufferedColor: Colors.white38,
                          backgroundColor: Colors.white24,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _VideoPoster extends StatelessWidget {
  const _VideoPoster({
    required this.thumbnailUrl,
    required this.title,
    required this.failed,
  });

  final String? thumbnailUrl;
  final String? title;
  final bool failed;

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        if (thumbnailUrl != null)
          AirmiusMediaImage(
            url: thumbnailUrl!,
            borderRadius: 0,
            semanticLabel: title,
          )
        else
          Container(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [
                  AirmiusColors.blue.withValues(alpha: 0.36),
                  AirmiusColors.cardSoft,
                  AirmiusColors.pink.withValues(alpha: 0.24),
                ],
              ),
            ),
          ),
        Container(color: Colors.black.withValues(alpha: 0.22)),
        Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                failed ? Icons.error_outline : Icons.play_circle_fill,
                color: Colors.white,
                size: 58,
              ),
              if (title != null) ...[
                const SizedBox(height: 8),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Text(
                    title!,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}
