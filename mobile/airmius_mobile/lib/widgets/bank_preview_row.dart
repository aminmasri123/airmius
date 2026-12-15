import 'package:flutter/material.dart';

class BankPreviewRow extends StatelessWidget {
  const BankPreviewRow({super.key, required this.row, required this.template});

  final Map row;
  final String template;

  @override
  Widget build(BuildContext context) {
    final number = (row['invoice'] as Map?)?['number'];
    final reason = row['reason']?.toString().trim() ?? '';
    final assignment = number ?? (reason.isEmpty ? row['status'] ?? '-' : reason);
    final line = template
        .replaceFirst('{row}', '${row['row'] ?? '?'}')
        .replaceFirst('{amount}', '${row['amount'] ?? '-'}')
        .replaceFirst('{assignment}', '$assignment');
    return Text(number != null && reason.isNotEmpty ? '$line\n$reason' : line);
  }
}
