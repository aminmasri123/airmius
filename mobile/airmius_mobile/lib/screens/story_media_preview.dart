import 'dart:async';

import 'package:flutter/material.dart';

import '../core/airmius_api_models.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_inline_video.dart';

Map<String, String> storyMediaHeaders(
  AirmiusStory story,
  String baseUrl,
  String? token,
) {
  final base = Uri.tryParse(baseUrl);
  final url = Uri.tryParse(story.mediaUrl);
  final value = token?.trim();
  if (value == null ||
      value.isEmpty ||
      story.expired ||
      base == null ||
      base.host.isEmpty ||
      !const ['https', 'http'].contains(base.scheme) ||
      url == null ||
      url.userInfo.isNotEmpty ||
      url.scheme != base.scheme ||
      url.host != base.host ||
      url.port != base.port ||
      url.path != '/api/v1/stories/${story.id}/media') {
    return const {};
  }
  return {'Authorization': 'Bearer $value'};
}

class StoryMediaPreview extends StatefulWidget {
  const StoryMediaPreview({
    super.key,
    required this.story,
    required this.height,
    required this.muted,
    required this.onMutedChanged,
    required this.onExpired,
    this.onEnded,
  });

  final AirmiusStory story;
  final double height;
  final bool muted;
  final ValueChanged<bool> onMutedChanged;
  final VoidCallback onExpired;
  final VoidCallback? onEnded;

  @override
  State<StoryMediaPreview> createState() => _StoryMediaPreviewState();
}

class _StoryMediaPreviewState extends State<StoryMediaPreview> {
  Timer? _expiry;
  NetworkImage? _image;
  bool _expired = false;

  @override
  void initState() {
    super.initState();
    final expiry = widget.story.expiresAt;
    if (expiry != null) {
      _expiry = Timer(expiry.difference(DateTime.now()), () {
        if (!mounted) return;
        setState(() => _expired = true);
        _releaseImage();
        widget.onExpired();
      });
    }
  }

  void _releaseImage() {
    final image = _image;
    if (image != null) unawaited(image.evict());
    _image = null;
  }

  @override
  void dispose() {
    _expiry?.cancel();
    _releaseImage();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final story = widget.story;
    if (_expired || story.expired) return const SizedBox.shrink();
    final services = AirmiusServicesScope.of(context);
    final headers = storyMediaHeaders(
      story,
      services.environment.apiBaseUrl,
      services.authState.session?.token,
    );
    final url = Uri.tryParse(story.mediaUrl);
    const unavailable = Center(child: Icon(Icons.image_not_supported_outlined));
    if (url == null ||
        url.host.isEmpty ||
        !const ['http', 'https'].contains(url.scheme) ||
        (url.path.startsWith('/api/v1/stories/') && headers.isEmpty)) {
      return unavailable;
    }
    if (story.mediaKind.toLowerCase().contains('video')) {
      return AirmiusInlineVideo(
        key: ValueKey(story.mediaUrl),
        url: story.mediaUrl,
        httpHeaders: headers,
        thumbnailUrl: headers.isEmpty ? story.thumbnailUrl : null,
        height: widget.height,
        borderRadius: 18,
        title: story.caption ?? 'Story Video',
        autoPlay: true,
        muted: widget.muted,
        onMutedChanged: widget.onMutedChanged,
        onEnded: widget.onEnded,
      );
    }
    // NetworkImage cache keys may not include credentials. Never reuse a
    // protected image between two views or two sessions.
    if (_image?.headers?['Authorization'] != headers['Authorization']) {
      _releaseImage();
    }
    _image ??= NetworkImage(
      headers.isEmpty
          ? story.mediaUrl
          : url
                .replace(
                  queryParameters: {
                    ...url.queryParameters,
                    'view': DateTime.now().microsecondsSinceEpoch.toString(),
                  },
                )
                .toString(),
      headers: headers,
    );
    return ClipRRect(
      borderRadius: BorderRadius.circular(18),
      child: Image(
        image: _image!,
        height: widget.height,
        width: double.infinity,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => unavailable,
      ),
    );
  }
}
