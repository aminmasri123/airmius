import 'package:flutter/material.dart';
import '../core/airmius_api_models.dart';

class MemberQualificationsScreen extends StatefulWidget {
  const MemberQualificationsScreen({
    super.key,
    required this.repository,
    required this.clubId,
    required this.memberId,
    required this.external,
    required this.name,
    required this.translate,
  });
  final AirmiusClubRepository repository;
  final int clubId;
  final int memberId;
  final bool external;
  final String name;
  final String Function(String) translate;

  @override
  State<MemberQualificationsScreen> createState() =>
      _MemberQualificationsState();
}

class _MemberQualificationsState extends State<MemberQualificationsScreen> {
  String t(String key) => widget.translate('membership.qualifications.$key');
  String get field => widget.external ? 'external_member_id' : 'user_id';
  late Future<List<JsonMap>> entries;
  @override
  void initState() {
    super.initState();
    entries = load();
  }

  Future<List<JsonMap>> load() => widget.repository.memberQualifications(
    widget.clubId,
    field,
    widget.memberId,
  );

  void reload() {
    final updated = load();
    setState(() {
      entries = updated;
    });
  }

  bool editable(JsonMap row) =>
      row['type'] == 'qualification' &&
      row['proof_status'] == 'not_required' &&
      row['visibility'] == 'membership_admins' &&
      row['is_sensitive'] != true &&
      row['license_number'] == null &&
      row['issuer'] == null &&
      row['remind_on'] == null;

  Future<void> edit([JsonMap? row]) async {
    var title = row?['title']?.toString() ?? '';
    var start = DateTime.tryParse('${row?['valid_from']}');
    var end = DateTime.tryParse('${row?['valid_until']}');
    var busy = false;
    String? error;
    final success = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => StatefulBuilder(
        builder: (ctx, refresh) {
          Widget date(
            String key,
            DateTime? value,
            ValueChanged<DateTime?> setDate,
          ) => ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(t(key)),
            subtitle: Text(
              value == null
                  ? '–'
                  : MaterialLocalizations.of(ctx).formatMediumDate(value),
            ),
            trailing: value == null
                ? const Icon(Icons.calendar_today)
                : IconButton(
                    tooltip: MaterialLocalizations.of(ctx).deleteButtonTooltip,
                    icon: const Icon(Icons.clear),
                    onPressed: busy ? null : () => refresh(() => setDate(null)),
                  ),
            onTap: busy
                ? null
                : () async {
                    final picked = await showDatePicker(
                      context: ctx,
                      initialDate: value ?? DateTime.now(),
                      firstDate: DateTime(1),
                      lastDate: DateTime(9999, 12, 31),
                    );
                    if (ctx.mounted && picked != null) {
                      refresh(() => setDate(picked));
                    }
                  },
          );
          return PopScope(
            canPop: !busy,
            child: AlertDialog(
              scrollable: true,
              title: Text(t(row == null ? 'create' : 'edit')),
              content: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(t('privacy')),
                  TextFormField(
                    initialValue: title,
                    enabled: !busy,
                    maxLength: 160,
                    decoration: InputDecoration(labelText: t('title')),
                    onChanged: (value) => refresh(() => title = value),
                  ),
                  date('from', start, (value) => start = value),
                  date('until', end, (value) => end = value),
                  if (error != null)
                    Text(
                      error!,
                      style: TextStyle(color: Theme.of(ctx).colorScheme.error),
                    ),
                ],
              ),
              actions: [
                TextButton(
                  onPressed: busy ? null : () => Navigator.pop(ctx, false),
                  child: Text(t('cancel')),
                ),
                FilledButton(
                  onPressed: busy || title.trim().isEmpty
                      ? null
                      : () async {
                          if (start != null &&
                              end != null &&
                              end!.isBefore(start!)) {
                            refresh(() => error = t('order'));
                            return;
                          }
                          refresh(() {
                            busy = true;
                            error = null;
                          });
                          try {
                            await widget.repository.saveMemberQualification(
                              widget.clubId,
                              row?['id'] as int?,
                              {
                                field: widget.memberId,
                                'type': 'qualification',
                                'title': title.trim(),
                                'valid_from': start
                                    ?.toIso8601String()
                                    .split('T')
                                    .first,
                                'valid_until': end
                                    ?.toIso8601String()
                                    .split('T')
                                    .first,
                                'proof_status': 'not_required',
                                'visibility': 'membership_admins',
                              },
                            );
                            if (ctx.mounted) Navigator.pop(ctx, true);
                          } catch (_) {
                            if (ctx.mounted) {
                              refresh(() {
                                busy = false;
                                error = t('failure');
                              });
                            }
                          }
                        },
                  child: Text(t('save')),
                ),
              ],
            ),
          );
        },
      ),
    );
    if (mounted && success == true) reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(t('heading'))),
    body: SafeArea(
      child: FutureBuilder<List<JsonMap>>(
        future: entries,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: TextButton(
                onPressed: () => reload(),
                child: Text(t('retry')),
              ),
            );
          }
          final rows = snapshot.data!;
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text(widget.name, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () => edit(),
                icon: const Icon(Icons.add),
                label: Text(t('create')),
              ),
              if (rows.isEmpty) Text(t('none')),
              for (final row in rows)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(row['title'].toString()),
                  subtitle: Text(
                    [
                      if (row['valid_from'] != null)
                        '${t('from')} ${row['valid_from']}',
                      if (row['valid_until'] != null)
                        '${t('until')} ${row['valid_until']}',
                      if (row['is_expired'] == true) t('expired'),
                    ].join('\n'),
                  ),
                  trailing: editable(row)
                      ? IconButton(
                          tooltip: t('edit'),
                          icon: const Icon(Icons.edit_outlined),
                          onPressed: () => edit(row),
                        )
                      : null,
                ),
            ],
          );
        },
      ),
    ),
  );
}
