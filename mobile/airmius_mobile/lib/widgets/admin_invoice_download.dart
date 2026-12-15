import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';

Future<void> saveAdminInvoice(
  BuildContext context,
  AirmiusApiClient client,
  String type,
  int id,
) async {
  final response = await client.adminBackofficeDocument(type, id);
  final data = response['data'] as Map;
  final bytes = base64Decode(data['content_base64'] as String);
  if (data['content_type'] != 'application/pdf' ||
      bytes.length < 5 ||
      ascii.decode(bytes.take(5).toList()) != '%PDF-') {
    throw const FormatException('Invalid PDF response');
  }
  if (!context.mounted) return;
  final filename = data['filename']?.toString().trim() ?? '';
  await FilePicker.platform.saveFile(
    dialogTitle: AirmiusScope.of(context).t('application.downloadDocument'),
    fileName: (filename.isEmpty ? 'invoice.pdf' : filename).replaceAll(
      RegExp(r'[^A-Za-z0-9_.-]'),
      '_',
    ),
    type: FileType.custom,
    allowedExtensions: const ['pdf'],
    bytes: bytes,
  );
}
