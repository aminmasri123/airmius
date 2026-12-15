import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart';
import 'package:pdfrx/pdfrx.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/airmius_external_url.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';

class FilePreviewScreen extends StatefulWidget {
  const FilePreviewScreen({
    super.key,
    required this.title,
    required this.body,
    required this.status,
    required this.icon,
    this.fileId,
    this.fileMeta,
    this.fileUrl,
    this.previewUrl,
    this.thumbnailUrl,
    this.isImage,
    this.uploadedAt,
    this.accessRights,
    this.onShare,
  });

  final String title;
  final String body;
  final String status;
  final IconData icon;
  final int? fileId;
  final String? fileMeta;
  final String? fileUrl;
  final String? previewUrl;
  final String? thumbnailUrl;
  final bool? isImage;
  final DateTime? uploadedAt;
  final AirmiusFileAccessRights? accessRights;
  final Future<void> Function()? onShare;

  @override
  State<FilePreviewScreen> createState() => _FilePreviewScreenState();
}

class _FilePreviewScreenState extends State<FilePreviewScreen> {
  late final AirmiusSession? _session;
  late final AirmiusAuthState _auth;
  bool _bound = false;
  bool _saving = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_bound) return;
    _bound = true;
    _auth = AirmiusServicesScope.of(context).authState;
    _session = _auth.session;
  }

  bool get _current => mounted && identical(_session, _auth.session);

  Future<void> _openFile() async {
    if (!_current || _saving) return;
    final t = AirmiusScope.of(context).t;
    final id = widget.fileId;
    if (id != null) {
      final session = _session;
      if (session == null ||
          !session.isAuthenticated ||
          id <= 0 ||
          widget.accessRights?['export']?.allowed == false) {
        _showMessage(t('filesPreview.unavailable'));
        return;
      }
      final environment = AirmiusServicesScope.of(context).environment;
      final client = http.Client();
      setState(() => _saving = true);
      try {
        final bytes = await managedFileBytes(
          client,
          Uri.parse(environment.apiBaseUrl),
          id,
          session.token,
        ).timeout(environment.requestTimeout);
        if (!mounted ||
            !_current ||
            !session.isAuthenticated ||
            ModalRoute.of(context)?.isCurrent != true) {
          return;
        }
        await FilePicker.platform.saveFile(
          dialogTitle: t('files.save'),
          fileName: widget.title.replaceAll(
            RegExp(r'[\\/:*?"<>|\p{C}]', unicode: true),
            '_',
          ),
          bytes: bytes,
        );
      } catch (_) {
        if (_current) _showMessage(t('filesPreview.unavailable'));
      } finally {
        client.close();
        if (mounted) setState(() => _saving = false);
      }
      return;
    }
    final uri = safeExternalHttpUrl(widget.fileUrl, httpsOnly: false);
    if (uri == null ||
        !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
      if (mounted) _showMessage(t('filesPreview.unavailable'));
    }
  }

  void _showMessage(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  String get _imageUrl => widget.previewUrl?.trim().isNotEmpty == true
      ? widget.previewUrl!.trim()
      : widget.thumbnailUrl?.trim().isNotEmpty == true
      ? widget.thumbnailUrl!.trim()
      : widget.fileUrl?.trim() ?? '';

  bool get _isImage {
    if (widget.isImage != null) return widget.isImage!;
    final value = '${widget.fileMeta} ${widget.fileUrl} ${widget.title}'
        .toLowerCase();
    return value.contains('image/') ||
        RegExp(r'\.(jpe?g|png|webp|gif|bmp)(?:\?|$)').hasMatch(value);
  }

  bool get _isPdf {
    final value = '${widget.fileMeta} ${widget.fileUrl} ${widget.title}'
        .toLowerCase();
    return value.contains('application/pdf') ||
        RegExp(r'\.pdf(?:\?|\s|$)').hasMatch(value);
  }

  Uri? get _pdfUri => safeExternalHttpUrl(
    resolveAirmiusImageUrl(widget.previewUrl) ??
        (widget.fileId != null
            ? resolveAirmiusImageUrl('/api/v1/files/${widget.fileId}/preview')
            : resolveAirmiusImageUrl(widget.fileUrl)),
    httpsOnly: false,
  );

  Map<String, String> _pdfHeaders(BuildContext context, Uri uri) {
    const origin = String.fromEnvironment(
      'AIRMIUS_API_BASE_URL',
      defaultValue: 'https://airmius.com',
    );
    final base = Uri.parse(origin);
    if (uri.origin != base.origin) return const {};
    final token = AirmiusServicesScope.of(context).authState.session?.token;
    return {
      if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
    };
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: _auth,
    builder: (context, _) => _current
        ? _preview(context)
        : Scaffold(
            appBar: AppBar(),
            body: SafeArea(
              child: Text(
                AirmiusScope.of(context).t('filesPreview.unavailable'),
              ),
            ),
          ),
  );

  Widget _preview(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Scaffold(
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            airmiusSurfaceColor(context),
        surfaceTintColor: Colors.transparent,
        title: Text(
          widget.title,
          style: TextStyle(fontWeight: FontWeight.w900),
        ),
      ),
      body: _isPdf && _pdfUri != null
          ? PdfViewer.uri(_pdfUri!, headers: _pdfHeaders(context, _pdfUri!))
          : PageFrame(
              title: widget.title,
              subtitle: widget.body,
              trailing: StatusPill(widget.status),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  AirmiusPanel(
                    gradient: true,
                    child: SizedBox(
                      height: 250,
                      child: _isImage && _imageUrl.isNotEmpty
                          ? AirmiusMediaImage(
                              url: _imageUrl,
                              fallbackUrls:
                                  widget.fileUrl != null &&
                                      widget.fileUrl!.trim() != _imageUrl
                                  ? [widget.fileUrl!.trim()]
                                  : const [],
                              height: 250,
                              borderRadius: 18,
                              semanticLabel: widget.title,
                              fallback: _PreviewPlaceholder(
                                icon: widget.icon,
                                label: t('filesPreview.unavailable'),
                              ),
                            )
                          : _PreviewPlaceholder(icon: widget.icon),
                    ),
                  ),
                  const SizedBox(height: 14),
                  AirmiusPanel(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Eyebrow(t('filesPreview.details')),
                        const SizedBox(height: 8),
                        _FileDetailRow(
                          label: t('filesPreview.type'),
                          value: widget.fileMeta?.trim().isNotEmpty == true
                              ? widget.fileMeta!.trim()
                              : t('shared.status.unknown'),
                        ),
                        if (widget.uploadedAt != null)
                          _FileDetailRow(
                            label: t('filesPreview.uploadedAt'),
                            value: DateFormat.yMMMd(
                              AirmiusScope.of(
                                context,
                              ).language.locale.toLanguageTag(),
                            ).add_Hm().format(widget.uploadedAt!.toLocal()),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  if (widget.accessRights != null) ...[
                    AirmiusFileRightsPanel(rights: widget.accessRights!),
                    const SizedBox(height: 14),
                  ],
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: [
                      AirmiusButton(
                        label: t('filesPreview.downloadAction'),
                        icon: Icons.download_outlined,
                        onPressed:
                            _saving ||
                                widget.accessRights?['export']?.allowed == false
                            ? null
                            : _openFile,
                      ),
                      AirmiusButton(
                        label: t('filesPreview.shareAction'),
                        icon: Icons.share_outlined,
                        secondary: true,
                        onPressed: widget.onShare,
                      ),
                    ],
                  ),
                ],
              ),
            ),
    );
  }
}

Future<Uint8List> managedFileBytes(
  http.Client client,
  Uri base,
  int id,
  String token,
) async {
  if (token.isEmpty ||
      id <= 0 ||
      !{'https', 'http'}.contains(base.scheme) ||
      base.userInfo.isNotEmpty ||
      (base.scheme == 'http' &&
          !{'127.0.0.1', 'localhost', '10.0.2.2', '::1'}.contains(base.host))) {
    throw StateError('Invalid file session.');
  }
  final request =
      http.Request('GET', base.resolve('/api/v1/files/$id/download'))
        ..followRedirects = false
        ..headers['Authorization'] = 'Bearer $token'
        ..headers['Accept'] = 'application/octet-stream';
  final response = await client.send(request);
  if (response.statusCode != 200 ||
      response.headers['content-disposition']?.toLowerCase().startsWith(
            'attachment;',
          ) !=
          true) {
    throw StateError('File unavailable.');
  }
  final bytes = BytesBuilder(copy: false);
  await for (final chunk in response.stream) {
    if (bytes.length + chunk.length > 51200 * 1024) {
      throw StateError('File too large.');
    }
    bytes.add(chunk);
  }
  if (bytes.isEmpty ||
      (response.contentLength != null &&
          bytes.length != response.contentLength)) {
    throw StateError('Incomplete file.');
  }
  return bytes.takeBytes();
}

class _PreviewPlaceholder extends StatelessWidget {
  const _PreviewPlaceholder({required this.icon, this.label});

  final IconData icon;
  final String? label;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: airmiusSurfaceSoftColor(context),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: airmiusBorderColor(context)),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(icon, color: airmiusAccentColor(context), size: 68),
          if (label != null) ...[
            const SizedBox(height: 12),
            Text(
              label!,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: airmiusMutedColor(context),
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _FileDetailRow extends StatelessWidget {
  const _FileDetailRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 108,
            child: Text(
              label,
              style: TextStyle(color: airmiusMutedColor(context)),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: TextStyle(
                color: airmiusTextColor(context),
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class AirmiusFileRightsPanel extends StatelessWidget {
  const AirmiusFileRightsPanel({required this.rights, super.key});

  final AirmiusFileAccessRights rights;

  static const _rows = [
    (key: 'read', label: 'files.rights.read', icon: Icons.visibility_outlined),
    (key: 'edit', label: 'files.rights.edit', icon: Icons.edit_outlined),
    (key: 'share', label: 'files.rights.share', icon: Icons.share_outlined),
    (key: 'delete', label: 'files.rights.delete', icon: Icons.delete_outline),
  ];

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return AirmiusPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Eyebrow(t('files.rights.title')),
          const SizedBox(height: 4),
          Text(
            t('files.rights.subtitle'),
            style: TextStyle(color: airmiusMutedColor(context), fontSize: 12),
          ),
          const SizedBox(height: 10),
          ..._rows.map((row) {
            final right = rights[row.key];
            final allowed = right?.allowed == true;
            final audience = right?.audience ?? 'owner';
            final audienceLabel = t('files.rights.audience.$audience');

            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 5),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(row.icon, color: airmiusAccentColor(context), size: 18),
                  const SizedBox(width: 9),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          t(row.label),
                          style: TextStyle(
                            color: airmiusTextColor(context),
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          audienceLabel,
                          style: TextStyle(
                            color: airmiusMutedColor(context),
                            fontSize: 12,
                          ),
                        ),
                      ],
                    ),
                  ),
                  StatusPill(
                    allowed
                        ? t('files.rights.allowed')
                        : t('files.rights.notAllowed'),
                  ),
                ],
              ),
            );
          }),
        ],
      ),
    );
  }
}
