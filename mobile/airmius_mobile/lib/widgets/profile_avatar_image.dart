import 'dart:async';

import 'package:flutter/material.dart';

import '../core/airmius_services_scope.dart';

final _privatePhotoPath = RegExp(
  r'^/profile-photos/[1-9][0-9]*/[a-f0-9]{32}/(?:avatar|thumb)$',
);

bool isProtectedProfilePhoto(String? url) =>
    url != null && _privatePhotoPath.hasMatch(Uri.tryParse(url)?.path ?? '');

Map<String, String> profilePhotoHeaders(
  String url,
  String apiBaseUrl,
  String? token,
) {
  final base = Uri.tryParse(apiBaseUrl);
  final target = Uri.tryParse(url);
  final value = token?.trim();
  if (value == null ||
      value.isEmpty ||
      base == null ||
      base.host.isEmpty ||
      !const ['https', 'http'].contains(base.scheme) ||
      target == null ||
      target.userInfo.isNotEmpty ||
      target.scheme != base.scheme ||
      target.host != base.host ||
      target.port != base.port ||
      !isProtectedProfilePhoto(url)) {
    return const {};
  }
  return {'Authorization': 'Bearer $value'};
}

class ProfileAvatarImage extends StatelessWidget {
  const ProfileAvatarImage({
    super.key,
    required this.url,
    required this.fallback,
  });

  final String? url;
  final Widget fallback;

  @override
  Widget build(BuildContext context) {
    final src = url;
    if (src == null) return fallback;
    if (!isProtectedProfilePhoto(src)) {
      return Image.network(
        src,
        fit: BoxFit.cover,
        webHtmlElementStrategy: WebHtmlElementStrategy.prefer,
        errorBuilder: (_, _, _) => fallback,
      );
    }
    final services = context
        .dependOnInheritedWidgetOfExactType<AirmiusServicesScope>()
        ?.container;
    if (services == null) return fallback;
    return ListenableBuilder(
      listenable: services.authState,
      builder: (context, _) {
        final headers = profilePhotoHeaders(
          src,
          services.environment.apiBaseUrl,
          services.authState.session?.token,
        );
        if (headers.isEmpty) return fallback;
        return _SessionPhoto(url: src, headers: headers, fallback: fallback);
      },
    );
  }
}

class _SessionPhoto extends StatefulWidget {
  const _SessionPhoto({
    required this.url,
    required this.headers,
    required this.fallback,
  });

  final String url;
  final Map<String, String> headers;
  final Widget fallback;

  @override
  State<_SessionPhoto> createState() => _SessionPhotoState();
}

class _SessionPhotoState extends State<_SessionPhoto> {
  static int _nextView = 0;
  NetworkImage? _image;

  void _release() {
    final image = _image;
    if (image != null) unawaited(image.evict());
    _image = null;
  }

  @override
  void didUpdateWidget(_SessionPhoto oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.url != widget.url ||
        oldWidget.headers['Authorization'] != widget.headers['Authorization']) {
      _release();
    }
  }

  @override
  void dispose() {
    _release();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // NetworkImage keys do not distinguish Authorization headers.
    _image ??= NetworkImage(
      Uri.parse(
        widget.url,
      ).replace(queryParameters: {'view': (++_nextView).toString()}).toString(),
      headers: widget.headers,
    );
    return Image(
      image: _image!,
      fit: BoxFit.cover,
      errorBuilder: (_, _, _) => widget.fallback,
    );
  }
}
