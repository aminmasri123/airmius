import 'package:flutter/material.dart';

import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_team_choices.dart';

/// Mounted only for team posts. A failed lookup must not look like an empty
/// team list or replace the chosen audience with another one.
class FeedTeamField extends StatefulWidget {
  const FeedTeamField({
    super.key,
    required this.teamId,
    required this.onChanged,
  });

  final int? teamId;
  final ValueChanged<int?>? onChanged;

  @override
  State<FeedTeamField> createState() => _FeedTeamFieldState();
}

class _FeedTeamFieldState extends State<FeedTeamField> {
  Future<List<JsonMap>>? _future;

  Future<List<JsonMap>> _load() async {
    final services = AirmiusServicesScope.of(context);
    final session = services.authState.session;
    final rows = await services
        .clientForSession(session)
        .teamChoices(
          mode: TeamChoiceMode.feed,
          stillActive: () => mounted && session == services.authState.session,
        );
    if (mounted &&
        session == services.authState.session &&
        widget.teamId != null &&
        !rows.any((row) => int.tryParse('${row['id']}') == widget.teamId)) {
      widget.onChanged?.call(null);
    }
    return rows;
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return FutureBuilder<List<JsonMap>>(
      future: _future ??= _load(),
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const LinearProgressIndicator();
        }
        if (snapshot.hasError) {
          return TextButton.icon(
            onPressed: () => setState(() {
              _future = _load();
            }),
            icon: const Icon(Icons.refresh),
            label: Text(t('common.retry')),
          );
        }
        final teams = {
          for (final row in snapshot.requireData)
            int.parse('${row['id']}'): teamChoiceLabel(row),
        };
        final selected = teams.containsKey(widget.teamId)
            ? widget.teamId
            : null;
        return DropdownButtonFormField<int?>(
          key: ValueKey(selected),
          isExpanded: true,
          initialValue: selected,
          decoration: InputDecoration(labelText: t('feed.team')),
          hint: Text(t('feed.noTeam')),
          items: [
            DropdownMenuItem<int?>(value: null, child: Text(t('feed.noTeam'))),
            for (final entry in teams.entries)
              DropdownMenuItem<int?>(
                value: entry.key,
                child: Text(entry.value, overflow: TextOverflow.ellipsis),
              ),
          ],
          onChanged: teams.isEmpty ? null : widget.onChanged,
        );
      },
    );
  }
}
