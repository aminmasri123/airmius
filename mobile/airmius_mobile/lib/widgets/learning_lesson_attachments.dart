import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/airmius_api_models.dart';
import '../core/airmius_external_url.dart';
import '../core/airmius_theme.dart';
import 'airmius_inline_video.dart';

enum LearningAttachmentKind { image, pdf, audio, video, document }

final _uuidFilenamePattern = RegExp(
  r'^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(\.[a-z0-9]{1,10})?$',
  caseSensitive: false,
);

const _imageExtensions = {'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif'};
const _audioExtensions = {'mp3', 'wav', 'ogg', 'm4a'};
const _videoExtensions = {'mp4', 'webm', 'mov', 'm4v', 'mkv', 'avi'};

bool isGeneratedUuidAttachmentName(String name) =>
    _uuidFilenamePattern.hasMatch(name.trim());

String learningAttachmentExtension(JsonMap attachment) {
  final url = '${attachment['url'] ?? ''}'.split(RegExp(r'[?#]')).first;
  final urlMatch = RegExp(r'\.([a-z0-9]{1,10})$', caseSensitive: false)
      .firstMatch(url);
  if (urlMatch != null) {
    return urlMatch.group(1)!.toUpperCase();
  }
  final name = '${attachment['name'] ?? attachment['title'] ?? ''}';
  final nameMatch = RegExp(r'\.([a-z0-9]{1,10})$', caseSensitive: false)
      .firstMatch(name);
  return nameMatch != null ? nameMatch.group(1)!.toUpperCase() : '';
}

LearningAttachmentKind learningAttachmentKind(JsonMap attachment) {
  final mime = '${attachment['mime_type'] ?? ''}'.toLowerCase();
  if (mime.startsWith('image/')) return LearningAttachmentKind.image;
  if (mime.startsWith('audio/')) return LearningAttachmentKind.audio;
  if (mime.startsWith('video/')) return LearningAttachmentKind.video;
  if (mime == 'application/pdf') return LearningAttachmentKind.pdf;

  final ext = learningAttachmentExtension(attachment).toLowerCase();
  if (_imageExtensions.contains(ext)) return LearningAttachmentKind.image;
  if (_audioExtensions.contains(ext)) return LearningAttachmentKind.audio;
  if (_videoExtensions.contains(ext)) return LearningAttachmentKind.video;
  if (ext == 'pdf') return LearningAttachmentKind.pdf;

  return LearningAttachmentKind.document;
}

String learningAttachmentCaption(JsonMap attachment) {
  final raw = '${attachment['name'] ?? attachment['title'] ?? ''}'.trim();
  if (raw.isEmpty || isGeneratedUuidAttachmentName(raw)) {
    return '';
  }
  return raw;
}

String learningAttachmentDisplayName(
  JsonMap attachment, {
  String fallback = 'Material',
}) {
  final caption = learningAttachmentCaption(attachment);
  if (caption.isNotEmpty) {
    return caption;
  }
  final ext = learningAttachmentExtension(attachment);
  if (ext == 'PDF') {
    return 'PDF';
  }
  return fallback;
}

class LearningLessonAttachments extends StatelessWidget {
  const LearningLessonAttachments({
    super.key,
    required this.attachments,
    this.fallbackLabel = 'Material',
  });

  final List<JsonMap> attachments;
  final String fallbackLabel;

  Future<void> _openUrl(String rawUrl) async {
    final uri = safeExternalHttpUrl(rawUrl);
    if (uri != null) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  void _openImageViewer(BuildContext context, String url, String caption) {
    showDialog<void>(
      context: context,
      builder: (dialogContext) => Dialog(
        insetPadding: const EdgeInsets.all(16),
        clipBehavior: Clip.antiAlias,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      caption.isNotEmpty ? caption : fallbackLabel,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.of(dialogContext).pop(),
                    icon: const Icon(Icons.close),
                  ),
                ],
              ),
            ),
            Flexible(
              child: InteractiveViewer(
                child: Image.network(
                  url,
                  fit: BoxFit.contain,
                  errorBuilder: (_, _, _) => const Padding(
                    padding: EdgeInsets.all(24),
                    child: Icon(Icons.broken_image_outlined, size: 48),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final valid = attachments
        .where((item) => '${item['url'] ?? ''}'.trim().isNotEmpty)
        .toList();
    if (valid.isEmpty) {
      return const SizedBox.shrink();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final file in valid) ...[
          _buildItem(context, file),
          const SizedBox(height: 10),
        ],
      ],
    );
  }

  Widget _buildItem(BuildContext context, JsonMap file) {
    final url = '${file['url']}'.trim();
    final kind = learningAttachmentKind(file);
    final ext = learningAttachmentExtension(file);
    final caption = learningAttachmentCaption(file);
    final label = learningAttachmentDisplayName(file, fallback: fallbackLabel);

    if (kind == LearningAttachmentKind.image) {
      return Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: airmiusTextColor(context).withValues(alpha: 0.12),
          ),
          color: airmiusSurfaceSoftColor(context),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            InkWell(
              onTap: () => _openImageViewer(context, url, caption),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 280),
                child: Image.network(
                  url,
                  fit: BoxFit.contain,
                  errorBuilder: (_, _, _) => const Padding(
                    padding: EdgeInsets.all(24),
                    child: Icon(Icons.broken_image_outlined, size: 36),
                  ),
                ),
              ),
            ),
            if (caption.isNotEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 8,
                ),
                child: Text(
                  caption,
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: airmiusMutedColor(context),
                  ),
                ),
              ),
          ],
        ),
      );
    }

    if (kind == LearningAttachmentKind.video) {
      return AirmiusInlineVideo(url: url, title: label);
    }

    final icon = kind == LearningAttachmentKind.pdf
        ? Icons.picture_as_pdf_outlined
        : kind == LearningAttachmentKind.audio
            ? Icons.audiotrack_outlined
            : Icons.description_outlined;

    return Material(
      color: airmiusSurfaceSoftColor(context),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: BorderSide(
          color: airmiusTextColor(context).withValues(alpha: 0.12),
        ),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => _openUrl(url),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          child: Row(
            children: [
              Icon(icon, size: 22),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  label,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(fontWeight: FontWeight.w600),
                ),
              ),
              if (ext.isNotEmpty) ...[
                const SizedBox(width: 8),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 8,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(999),
                    border: Border.all(
                      color: airmiusTextColor(context).withValues(alpha: 0.16),
                    ),
                  ),
                  child: Text(
                    ext,
                    style: const TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
              const SizedBox(width: 6),
              const Icon(Icons.open_in_new, size: 18),
            ],
          ),
        ),
      ),
    );
  }
}
