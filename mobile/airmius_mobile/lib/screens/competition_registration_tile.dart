import 'package:flutter/material.dart';
import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/competition_labels.dart';

bool canAcceptNomination(AirmiusJson row) =>
    row['my_nomination_accepted'] == false &&
    ['nominated', 'pending_confirmation'].contains(row['status']);

String nominationText(BuildContext context, String key) {
  const messages = {
    'accept': {
      'de': 'Teilnahme zusagen',
      'en': 'Accept nomination',
      'fr': 'Accepter la sélection',
      'ar': 'قبول الترشيح',
    },
    'accepted': {
      'de': 'Du hast zugesagt.',
      'en': 'You accepted.',
      'fr': 'Vous avez accepté.',
      'ar': 'وافقت على الترشيح.',
    },
    'count': {
      'de': 'Zusagen',
      'en': 'Acceptances',
      'fr': 'Acceptations',
      'ar': 'الموافقات',
    },
    'expired': {
      'de': 'Die Meldefrist ist abgelaufen.',
      'en': 'The registration deadline has passed.',
      'fr': 'Le délai d’inscription est dépassé.',
      'ar': 'انتهت مهلة التسجيل.',
    },
  };
  return messages[key]![AirmiusScope.of(context).language.name]!;
}

class CompetitionRegistrationTile extends StatelessWidget {
  const CompetitionRegistrationTile({
    super.key,
    required this.row,
    required this.showFeeHint,
    this.onAccept,
  });

  final AirmiusJson row;
  final bool showFeeHint;
  final VoidCallback? onAccept;

  @override
  Widget build(BuildContext context) {
    final language = AirmiusScope.of(context).language;
    String label(String key) => competitionLabel(language, key);
    final license = row['license_status']?.toString().trim() ?? '';
    final details = [
      if (license.isNotEmpty) label('license_$license'),
      if (row['start_fee_cents'] != null)
        "${label('start_fee_cents')} ${row['start_fee_cents']}",
      if (row['my_nomination_accepted'] == true)
        nominationText(context, 'accepted'),
      if ((row['accepted_count'] ?? 0) > 0)
        "${nominationText(context, 'count')} · ${row['accepted_count']}",
    ];
    final tile = ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text("\u2066#${row['id']}\u2069 · ${label('${row['status']}')}"),
      subtitle: details.isEmpty && !showFeeHint
          ? null
          : Text(
              [
                if (details.isNotEmpty) details.join(' · '),
                if (showFeeHint) label('feeDue'),
              ].join('\n'),
            ),
    );
    if (onAccept == null || !canAcceptNomination(row)) return tile;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        tile,
        OutlinedButton(
          onPressed: onAccept,
          child: Text(nominationText(context, 'accept')),
        ),
      ],
    );
  }
}
