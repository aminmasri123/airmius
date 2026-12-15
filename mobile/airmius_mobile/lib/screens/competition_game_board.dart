import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import 'planning_widgets.dart';

class CompetitionGameBoardScreen extends StatelessWidget {
  const CompetitionGameBoardScreen({
    super.key,
    required this.client,
    required this.competitionId,
  });
  final AirmiusApiClient client;
  final int competitionId;

  @override
  Widget build(BuildContext context) => _CompetitionGameBoard(
    // Keep in-flight requests and unsaved fields bound to the original team.
    key: ValueKey((client, competitionId)),
    client: client,
    competitionId: competitionId,
  );
}

class _CompetitionGameBoard extends StatefulWidget {
  const _CompetitionGameBoard({
    super.key,
    required this.client,
    required this.competitionId,
  });
  final AirmiusApiClient client;
  final int competitionId;

  @override
  State<_CompetitionGameBoard> createState() => _CompetitionGameBoardState();
}

class _CompetitionGameBoardState extends State<_CompetitionGameBoard> {
  AirmiusJson data = {};
  int? selectedGameId, selectedPlayerId;
  List<AirmiusJson> entries = [];
  bool saving = false;
  bool get busy => saving || loading;
  bool loading = false;
  String? error;
  String? saveError;

  String t(String key) => planningText(context, key);
  List<AirmiusJson> get games => planningRows(data['games']);
  AirmiusJson? get game =>
      games.where((row) => row['id'] == selectedGameId).firstOrNull;
  List<AirmiusJson> get roster => planningRows(data['roster_entries']);
  bool get canEditGames =>
      data['can_edit'] == true && ['planned', 'open'].contains(data['status']);
  bool get canEdit {
    final lineup = game?['lineup'];
    return canEditGames && (lineup == null || lineup['status'] == 'draft');
  }

  int get maxStarters => data['sport_type'] == 'basketball' ? 5 : 11;
  int get starters => entries.where((e) => e['role'] == 'starter').length;

  @override
  void initState() {
    super.initState();
    reload();
  }

  Future<void> reload({int? preferredGameId}) async {
    if (loading) return;
    setState(() => loading = true);
    try {
      final loaded = planningData(
        await widget.client.planningCompetition(widget.competitionId),
      );
      if (!mounted) return;
      setState(() {
        data = loaded;
        selectedGameId = preferredGameId ?? selectedGameId;
        if (!games.any((row) => row['id'] == selectedGameId)) {
          selectedGameId = games.isEmpty ? null : games.last['id'] as int;
        }
        selectGame(selectedGameId);
      });
    } catch (e) {
      if (mounted) showFailure(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  void showFailure(Object failure) {
    setState(() {
      if (failure is AirmiusApiException &&
          [401, 403, 404].contains(failure.statusCode)) {
        data = {};
        selectGame(null);
      }
      if (saving && !loading && selectedGameId != null) {
        saveError = planningError(context, failure);
      } else {
        error = planningError(context, failure);
      }
    });
  }

  void selectGame(int? id) {
    error = null;
    saveError = null;
    selectedGameId = id;
    selectedPlayerId = null;
    final row = games.where((item) => item['id'] == id).firstOrNull;
    final lineup = row?['lineup'];
    entries = planningRows(lineup is Map ? lineup['entries'] : null)
        .map(
          (e) => <String, dynamic>{
            'competition_roster_entry_id': e['competition_roster_entry_id'],
            'role': e['role'],
            'position': e['position'],
            'shirt_number': e['shirt_number'] ?? '',
            'board_x': e['board_x'],
            'board_y': e['board_y'],
          },
        )
        .toList();
  }

  Future<void> editGame([AirmiusJson? current]) async {
    int? createdId;
    final changed = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => PlanningEditor(
          title: current == null ? t('new') : t('edit'),
          initial: {
            'opponent': current?['opponent'] ?? '',
            'scheduled_at': planningApiTime(current?['scheduled_at']),
          },
          fields: (f) => [
            f.text('opponent', required: true, max: 120),
            f.date('scheduled_at', time: true, required: false),
          ],
          save: (v) async {
            final body = <String, dynamic>{
              'opponent': v['opponent'],
              'scheduled_at': planningDate(
                v['scheduled_at'],
              )?.toUtc().toIso8601String(),
            };
            if (current == null) {
              final response = await widget.client.addPlanningGame(
                widget.competitionId,
                body,
              );
              createdId = planningId(planningData(response)["id"]);
              return response;
            }
            return widget.client.updatePlanningGame(
              widget.competitionId,
              current['id'] as int,
              body,
            );
          },
        ),
      ),
    );
    if (changed == true && mounted) await reload(preferredGameId: createdId);
  }

  void addPlayer(int id) {
    if (busy ||
        !canEdit ||
        entries.any((e) => e['competition_roster_entry_id'] == id)) {
      return;
    }
    setState(() {
      entries.add({
        'competition_roster_entry_id': id,
        'role': 'substitute',
        'position': null,
        'shirt_number': '',
        'board_x': null,
        'board_y': null,
      });
      selectedPlayerId = id;
    });
  }

  void place(AirmiusJson entry, double x, double y) {
    if (busy ||
        !canEdit ||
        entry['role'] != 'starter' && starters >= maxStarters) {
      return;
    }
    setState(() {
      entry['role'] = 'starter';
      entry['board_x'] = x.round().clamp(5, 95);
      entry['board_y'] = y.round().clamp(7, 93);
      selectedPlayerId = null;
    });
  }

  String name(AirmiusJson entry) =>
      '${roster.where((r) => r['id'] == entry['competition_roster_entry_id']).firstOrNull?['display_name'] ?? ''}';

  Future<void> save() async {
    if (busy || !canEdit) return;
    final numbers = entries.map((e) => '${e['shirt_number']}').toList();
    if (numbers.isEmpty || !numbers.every(RegExp(r'^[0-9]{1,3}$').hasMatch)) {
      setState(
        () => saveError = '${t('shirt_number')}: ${t('invalidNumber')} (0–999)',
      );
      return;
    }
    if (numbers.map(int.parse).toSet().length != numbers.length) {
      final message = switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de =>
          'Jede Trikotnummer darf pro Spiel nur einmal vorkommen.',
        AirmiusLanguage.en => 'Shirt numbers must be unique in this game.',
        AirmiusLanguage.fr =>
          'Chaque numéro de maillot doit être unique pour ce match.',
        AirmiusLanguage.ar => 'يجب عدم تكرار أرقام القمصان في هذه المباراة.',
      };
      setState(() => saveError = message);
      return;
    }
    setState(() {
      saving = true;
      error = null;
      saveError = null;
    });
    try {
      final response = await widget.client.savePlanningGameLineup(
        widget.competitionId,
        selectedGameId!,
        {'entries': entries},
      );
      if (!mounted) return;
      planningData(response);
      await reload();
    } catch (e) {
      if (mounted) showFailure(e);
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final available = roster
        .where(
          (r) =>
              (data['eligible_roster_ids'] as List? ?? []).contains(r['id']) &&
              !entries.any((e) => e['competition_roster_entry_id'] == r['id']),
        )
        .toList();
    return Scaffold(
      appBar: AppBar(
        title: Text(t('games')),
        actions: [
          IconButton(
            tooltip: t('refresh'),
            onPressed: busy ? null : reload,
            icon: const Icon(Icons.refresh),
          ),
          if (canEditGames)
            IconButton(
              tooltip: t('new'),
              onPressed: busy ? null : editGame,
              icon: const Icon(Icons.add),
            ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (error != null) PlanningError(error!),
          if (busy) const LinearProgressIndicator(),
          if (!loading && error == null && games.isEmpty) Text(t('empty')),
          if (games.isNotEmpty)
            Row(
              children: [
                Expanded(
                  child: DropdownButtonFormField<int>(
                    key: ValueKey(selectedGameId),
                    initialValue: selectedGameId,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: t('games')),
                    items: [
                      for (final row in games)
                        DropdownMenuItem(
                          value: row['id'] as int,
                          child: Text(
                            '${row['opponent']} · ${planningTime(row['scheduled_at'])}',
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                    ],
                    onChanged: busy
                        ? null
                        : (id) => setState(() => selectGame(id)),
                  ),
                ),
                if (canEditGames && game != null)
                  IconButton(
                    tooltip: t('edit'),
                    onPressed: busy ? null : () => editGame(game),
                    icon: const Icon(Icons.edit_outlined),
                  ),
              ],
            ),
          if (game != null) ...[
            const SizedBox(height: 16),
            if (!canEdit) Text(t('readOnly')),
            Text(
              '${t('field')} $starters/$maxStarters',
              style: Theme.of(context).textTheme.titleMedium,
            ),
            if (canEdit)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: DropdownButtonFormField<int>(
                  key: ValueKey('add:${entries.length}'),
                  initialValue: null,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: t('addPlayer')),
                  items: [
                    for (final r in available)
                      DropdownMenuItem(
                        value: r['id'] as int,
                        child: Text('${r['display_name']}'),
                      ),
                  ],
                  onChanged: busy
                      ? null
                      : (id) {
                          if (id != null) addPlayer(id);
                        },
                ),
              ),
            AspectRatio(
              aspectRatio: 3 / 4,
              child: LayoutBuilder(
                builder: (context, limits) {
                  final width = limits.maxWidth, height = limits.maxHeight;
                  return GestureDetector(
                    onTapUp: !canEdit || selectedPlayerId == null
                        ? null
                        : (details) {
                            final row = entries
                                .where(
                                  (e) =>
                                      e['competition_roster_entry_id'] ==
                                      selectedPlayerId,
                                )
                                .firstOrNull;
                            if (row != null) {
                              place(
                                row,
                                details.localPosition.dx / width * 100,
                                details.localPosition.dy / height * 100,
                              );
                            }
                          },
                    child: Container(
                      decoration: BoxDecoration(
                        color: data['sport_type'] == 'basketball'
                            ? const Color(0xff9c643a)
                            : const Color(0xff176143),
                        border: Border.all(color: Colors.white70, width: 2),
                      ),
                      child: Stack(
                        children: [
                          Positioned.fill(
                            child: Padding(
                              padding: const EdgeInsets.all(12),
                              child: Container(
                                decoration: BoxDecoration(
                                  border: Border.all(
                                    color: Colors.white54,
                                    width: 2,
                                  ),
                                ),
                              ),
                            ),
                          ),
                          Positioned(
                            top: height / 2,
                            left: 12,
                            right: 12,
                            child: const Divider(
                              color: Colors.white54,
                              thickness: 2,
                            ),
                          ),
                          for (final entry in entries.where(
                            (e) =>
                                e['role'] == 'starter' &&
                                e['board_x'] != null &&
                                e['board_y'] != null,
                          ))
                            Positioned(
                              left:
                                  width * (entry['board_x'] as num) / 100 - 24,
                              top:
                                  height * (entry['board_y'] as num) / 100 - 24,
                              child: GestureDetector(
                                onPanUpdate: !canEdit
                                    ? null
                                    : (details) => place(
                                        entry,
                                        (entry['board_x'] as num) +
                                            details.delta.dx / width * 100,
                                        (entry['board_y'] as num) +
                                            details.delta.dy / height * 100,
                                      ),
                                child: Tooltip(
                                  message: name(entry),
                                  child: CircleAvatar(
                                    radius: 24,
                                    backgroundColor: Colors.blue.shade700,
                                    foregroundColor: Colors.white,
                                    child: Text(
                                      '${entry['shirt_number']}'.isEmpty
                                          ? '?'
                                          : '${entry['shirt_number']}',
                                      style: const TextStyle(
                                        fontWeight: FontWeight.bold,
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
            if (canEdit)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Text(t('placePlayer')),
              ),
            for (final entry in entries)
              Padding(
                key: ObjectKey(entry),
                padding: const EdgeInsets.symmetric(vertical: 5),
                child: Column(
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            name(entry),
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                        SizedBox(
                          width: 64,
                          child: Semantics(
                            label: '${t('shirt_number')}: ${name(entry)}',
                            child: TextFormField(
                              key: ValueKey(
                                'number:${entry['competition_roster_entry_id']}',
                              ),
                              initialValue: '${entry['shirt_number']}',
                              enabled: canEdit && !busy,
                              keyboardType: TextInputType.number,
                              maxLength: 3,
                              decoration: const InputDecoration(
                                hintText: '#',
                                counterText: '',
                              ),
                              onChanged: (v) => setState(() {
                                entry['shirt_number'] = v;
                                saveError = null;
                              }),
                            ),
                          ),
                        ),
                        IconButton(
                          tooltip: entry['role'] == 'starter'
                              ? t('bench')
                              : t('field'),
                          onPressed: !canEdit || busy
                              ? null
                              : () => setState(() {
                                  if (entry['role'] == 'starter') {
                                    entry['role'] = 'substitute';
                                    entry['board_x'] = null;
                                    entry['board_y'] = null;
                                  } else {
                                    selectedPlayerId =
                                        entry['competition_roster_entry_id']
                                            as int;
                                  }
                                }),
                          icon: Icon(
                            entry['role'] == 'starter'
                                ? Icons.move_down
                                : Icons.touch_app_outlined,
                          ),
                        ),
                        if (canEdit)
                          IconButton(
                            tooltip: t('delete'),
                            onPressed: busy
                                ? null
                                : () => setState(() => entries.remove(entry)),
                            icon: const Icon(Icons.close),
                          ),
                      ],
                    ),
                    TextFormField(
                      key: ValueKey(
                        'position:${entry['competition_roster_entry_id']}',
                      ),
                      initialValue: entry['position']?.toString() ?? '',
                      enabled: canEdit && !busy,
                      maxLength: 80,
                      decoration: InputDecoration(
                        labelText: "${t('position')} · ${name(entry)}",
                        counterText: '',
                      ),
                      onChanged: (v) => entry['position'] = v,
                    ),
                  ],
                ),
              ),
            if (saveError != null)
              Semantics(liveRegion: true, child: PlanningError(saveError!)),
            if (canEdit)
              Padding(
                padding: const EdgeInsets.only(top: 16),
                child: FilledButton.icon(
                  onPressed: busy || entries.isEmpty ? null : save,
                  icon: const Icon(Icons.save_outlined),
                  label: Text(t('save')),
                ),
              ),
          ],
        ],
      ),
    );
  }
}
