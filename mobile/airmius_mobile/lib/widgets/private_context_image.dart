import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../core/airmius_services_scope.dart';

final _privatePath = RegExp(
  r'^/api/v1/(?:posts/[^/]+/image|files/\d+/preview)/?$',
);

bool isPrivateContextImage(String url) =>
    _privatePath.hasMatch(Uri.tryParse(url)?.path ?? '');

/// Prevent credentials from entering a NetworkImage cache key or diagnostics.
class PrivateContextImage extends StatelessWidget {
  const PrivateContextImage({
    super.key,
    required this.url,
    required this.fallback,
    this.semanticLabel,
  });

  final String url;
  final Widget fallback;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final services = context
        .dependOnInheritedWidgetOfExactType<AirmiusServicesScope>()
        ?.container;
    if (services == null) return fallback;
    final base = Uri.tryParse(services.environment.apiBaseUrl);
    final target = Uri.tryParse(url);
    if (base == null ||
        target == null ||
        target.userInfo.isNotEmpty ||
        !{'https', 'http'}.contains(base.scheme) ||
        base.host.isEmpty ||
        target.scheme != base.scheme ||
        target.host != base.host ||
        target.port != base.port ||
        !_privatePath.hasMatch(target.path)) {
      return fallback;
    }
    final auth = services.authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        final session = auth.session;
        if (session == null ||
            !auth.isAuthenticated ||
            !session.isAuthenticated) {
          return fallback;
        }
        return _SessionImage(
          key: ObjectKey(session),
          url: target,
          fallback: fallback,
          semanticLabel: semanticLabel,
        );
      },
    );
  }
}

class _SessionImage extends StatefulWidget {
  const _SessionImage({
    super.key,
    required this.url,
    required this.fallback,
    required this.semanticLabel,
  });
  final Uri url;
  final Widget fallback;
  final String? semanticLabel;

  @override
  State<_SessionImage> createState() => _SessionImageState();
}

class _SessionImageState extends State<_SessionImage> {
  http.Client? _client;
  MemoryImage? _image;
  bool _requested = false;
  bool _failed = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_requested) unawaited(_load());
  }

  @override
  void didUpdateWidget(_SessionImage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.url != widget.url) {
      _release();
      unawaited(_load());
    }
  }

  Future<void> _load() async {
    _requested = true;
    _failed = false;
    final services = AirmiusServicesScope.of(context);
    final session = services.authState.session;
    if (session == null || !session.isAuthenticated) {
      _failed = true;
      return;
    }
    final client = _client = http.Client();
    try {
      final request = http.Request('GET', widget.url)
        ..followRedirects = false
        ..headers['Authorization'] = 'Bearer ${session.token}'
        ..headers['Accept'] = 'image/*';
      final bytes = await _read(
        client,
        request,
      ).timeout(services.environment.requestTimeout);
      if (!mounted ||
          _client != client ||
          !identical(session, services.authState.session) ||
          !session.isAuthenticated) {
        return;
      }
      setState(() {
        _image = MemoryImage(bytes);
      });
    } catch (_) {
      if (mounted && _client == client) setState(() => _failed = true);
    } finally {
      if (_client == client) _client = null;
      client.close();
    }
  }

  Future<Uint8List> _read(http.Client client, http.Request request) async {
    final response = await client.send(request);
    if (response.statusCode != 200 ||
        response.headers['content-type']?.toLowerCase().startsWith('image/') !=
            true) {
      throw StateError('Image unavailable.');
    }
    final bytes = BytesBuilder(copy: false);
    await for (final chunk in response.stream) {
      if (bytes.length + chunk.length > 50 * 1024 * 1024) {
        throw StateError('Image too large.');
      }
      bytes.add(chunk);
    }
    if (bytes.isEmpty) throw StateError('Empty image.');
    return bytes.takeBytes();
  }

  void _release() {
    _client?.close();
    _client = null;
    final image = _image;
    if (image != null) unawaited(image.evict());
    _image = null;
  }

  @override
  void dispose() {
    _release();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final image = _image;
    if (_failed) return widget.fallback;
    if (image == null) return const SizedBox.expand();
    return Image(
      image: image,
      fit: BoxFit.cover,
      width: double.infinity,
      height: double.infinity,
      semanticLabel: widget.semanticLabel,
      errorBuilder: (_, _, _) => widget.fallback,
    );
  }
}
