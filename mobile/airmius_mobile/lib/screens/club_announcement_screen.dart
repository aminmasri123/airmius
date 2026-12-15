import 'package:flutter/material.dart';
import '../widgets/airmius_form.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../models/club_summary.dart';
import '../widgets/airmius_widgets.dart';

String resolveAnnouncementClubName(String text, String clubName) {
  final name = clubName.trim();
  if (name.isEmpty) return text;
  return text.replaceAll(
    RegExp(
      r'\[(?:Vereinsname|Club name)\]|\((?:Vereinsname|Club name)\)',
      caseSensitive: false,
    ),
    name,
  );
}

class ClubAnnouncementScreen extends StatefulWidget {
  const ClubAnnouncementScreen({
    super.key,
    required this.club,
    this.openCreateOnStart = false,
    this.initialAnnouncementId,
  });

  final ClubSummary club;
  final bool openCreateOnStart;
  final int? initialAnnouncementId;

  @override
  State<ClubAnnouncementScreen> createState() => _ClubAnnouncementScreenState();
}

class _ClubAnnouncementScreenState extends State<ClubAnnouncementScreen> {
  bool _loading = false;
  String? _error;
  List<AirmiusClubAnnouncement> _items = const [];
  int? _readingId;
  bool _initialCreateOpened = false;
  bool _initialAnnouncementOpened = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loading && _items.isEmpty && _error == null) _load();
    if (widget.openCreateOnStart && !_initialCreateOpened) {
      _initialCreateOpened = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _create();
      });
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final items = await AirmiusServicesScope.of(
        context,
      ).repositories.clubs.announcements(widget.club.id);
      if (mounted) {
        setState(() {
          _items = items;
          _loading = false;
        });
        _openInitialAnnouncement(items);
      }
    } on AirmiusApiException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.userMessage;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = AirmiusScope.of(context).t('clubs.announcements.loadError');
          _loading = false;
        });
      }
    }
  }

  void _openInitialAnnouncement(List<AirmiusClubAnnouncement> items) {
    if (_initialAnnouncementOpened || widget.initialAnnouncementId == null) {
      return;
    }
    _initialAnnouncementOpened = true;
    final item = items.cast<AirmiusClubAnnouncement?>().firstWhere(
      (entry) => entry?.id == widget.initialAnnouncementId,
      orElse: () => null,
    );
    if (item == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _showAnnouncement(item);
    });
  }

  Future<void> _showAnnouncement(AirmiusClubAnnouncement item) async {
    await showDialog<void>(
      context: context,
      builder: (dialogContext) => Dialog(
        insetPadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 32),
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 620, maxHeight: 720),
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    TextButton.icon(
                      onPressed: () => Navigator.pop(dialogContext),
                      icon: const Icon(Icons.history),
                      label: Text(
                        AirmiusScope.of(context).t('clubs.announcements.older'),
                      ),
                    ),
                    const Spacer(),
                    IconButton(
                      tooltip: MaterialLocalizations.of(
                        context,
                      ).closeButtonTooltip,
                      onPressed: () => Navigator.pop(dialogContext),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
                const Divider(),
                Flexible(
                  child: SingleChildScrollView(
                    child: _AnnouncementCard(
                      item: item,
                      reading: _readingId == item.id,
                      onRead: () => _read(item),
                      onDelete: item.canDelete ? () => _delete(item) : null,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    if (item.canRead && !item.readByMe && mounted) await _read(item);
  }

  Future<void> _read(AirmiusClubAnnouncement item) async {
    if (!item.canRead || item.readByMe || _readingId != null) return;
    setState(() => _readingId = item.id);
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.clubs.acknowledgeAnnouncement(widget.club.id, item.id);
      if (mounted) {
        setState(() {
          _items = _items
              .map(
                (entry) => entry.id == item.id
                    ? AirmiusClubAnnouncement(
                        id: entry.id,
                        clubId: entry.clubId,
                        title: entry.title,
                        body: entry.body,
                        audienceType: entry.audienceType,
                        teamId: entry.teamId,
                        teamName: entry.teamName,
                        authorName: entry.authorName,
                        publishedAt: entry.publishedAt,
                        readByMe: true,
                        readCount: entry.readCount + 1,
                        canManage: entry.canManage,
                        canEdit: entry.canEdit,
                        canPublish: entry.canPublish,
                        canDelete: entry.canDelete,
                        publicationStatus: entry.publicationStatus,
                      )
                    : entry,
              )
              .toList();
        });
      }
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              AirmiusScope.of(context).t('clubs.announcements.readError'),
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _readingId = null);
    }
  }

  Future<void> _create([AirmiusClubAnnouncement? existing]) async {
    if (!widget.club.canEditAnnouncements) return;
    final payload = await showDialog<JsonMap>(
      context: context,
      builder: (_) => _CreateAnnouncementDialog(
        clubId: widget.club.id,
        clubName: widget.club.name,
        teams: widget.club.teamList,
        existing: existing,
        canPublish: widget.club.canPublishAnnouncements,
      ),
    );
    if (payload == null || !mounted) return;
    try {
      if (existing == null) {
        await AirmiusServicesScope.of(
          context,
        ).repositories.clubs.createAnnouncement(widget.club.id, payload);
      } else {
        await AirmiusServicesScope.of(context).repositories.clubs
            .updateAnnouncement(widget.club.id, existing.id, payload);
      }
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              AirmiusScope.of(context).t('clubs.announcements.created'),
            ),
          ),
        );
      }
    } on AirmiusApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
    }
  }

  Future<void> _publish(AirmiusClubAnnouncement item) async {
    if (!item.canPublish) return;
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.clubs.publishAnnouncement(widget.club.id, item.id);
      await _load();
    } on AirmiusApiException catch (error) {
      if (mounted) _message(error.userMessage);
    }
  }

  Future<void> _delete(AirmiusClubAnnouncement item) async {
    if (!item.canDelete) return;
    final confirmed = await _confirmDelete(item.title);
    if (!confirmed || !mounted) return;
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.clubs.deleteAnnouncement(widget.club.id, item.id);
      await _load();
    } on AirmiusApiException catch (error) {
      if (mounted) _message(error.userMessage);
    }
  }

  Future<bool> _confirmDelete(String label) async =>
      await showDialog<bool>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text(AirmiusScope.of(context).t('common.delete')),
          content: Text(label),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: Text(AirmiusScope.of(context).t('common.cancel')),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              child: Text(AirmiusScope.of(context).t('common.delete')),
            ),
          ],
        ),
      ) ??
      false;

  void _message(String value) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(value)));
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        AirmiusPanel(
          gradient: true,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              IconBadge(
                icon: Icons.campaign_outlined,
                color: airmiusAccentColor(context),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Eyebrow(scope.t('clubs.announcements.eyebrow')),
                    const SizedBox(height: 5),
                    Text(
                      scope.t('clubs.announcements.subtitle'),
                      style: TextStyle(
                        color: airmiusMutedColor(context),
                        height: 1.35,
                      ),
                    ),
                  ],
                ),
              ),
              if (widget.club.canEditAnnouncements && _items.isNotEmpty)
                IconButton(
                  tooltip: scope.t('clubs.announcements.create'),
                  onPressed: _loading ? null : _create,
                  icon: const Icon(Icons.add_circle_outline),
                ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        if (_loading)
          AirmiusPanel(
            child: LinearProgressIndicator(color: airmiusAccentColor(context)),
          )
        else if (_error != null)
          AirmiusPanel(
            borderColor: AirmiusColors.red.withValues(alpha: .5),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  _error!,
                  style: const TextStyle(
                    color: AirmiusColors.red,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 10),
                AirmiusButton(
                  label: scope.t('clubs.announcements.retry'),
                  icon: Icons.refresh,
                  secondary: true,
                  onPressed: _load,
                ),
              ],
            ),
          )
        else if (_items.isEmpty)
          AirmiusPanel(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  scope.t('clubs.announcements.empty'),
                  style: TextStyle(
                    color: airmiusMutedColor(context),
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  scope.t('clubs.announcements.emptyBody'),
                  style: TextStyle(color: airmiusMutedColor(context)),
                ),
                if (widget.club.canEditAnnouncements) ...[
                  const SizedBox(height: 10),
                  AirmiusButton(
                    label: scope.t('clubs.announcements.create'),
                    icon: Icons.add_outlined,
                    onPressed: _create,
                  ),
                ],
              ],
            ),
          )
        else
          for (final item in _items) ...[
            _AnnouncementCard(
              item: item,
              reading: _readingId == item.id,
              onRead: () => _read(item),
              onEdit:
                  item.canEdit &&
                      item.canRevise &&
                      (item.publicationStatus != 'scheduled' || item.canPublish)
                  ? () => _create(item)
                  : null,
              onPublish: item.canPublish && item.canRevise
                  ? () => _publish(item)
                  : null,
              onDelete: item.canDelete ? () => _delete(item) : null,
            ),
            const SizedBox(height: 12),
          ],
      ],
    );
  }
}

class ClubAnnouncementDeepLinkScreen extends StatefulWidget {
  const ClubAnnouncementDeepLinkScreen({
    super.key,
    required this.clubId,
    this.announcementId,
  });

  final int clubId;
  final int? announcementId;

  @override
  State<ClubAnnouncementDeepLinkScreen> createState() =>
      _ClubAnnouncementDeepLinkScreenState();
}

class _ClubAnnouncementDeepLinkScreenState
    extends State<ClubAnnouncementDeepLinkScreen> {
  Future<ClubSummary>? _club;
  Future<AirmiusClubAnnouncement>? _announcement;
  bool _readAcknowledged = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.announcementId == null) {
      _club ??= _loadClub();
    } else {
      _announcement ??= _loadAnnouncement();
    }
  }

  Future<AirmiusClubAnnouncement> _loadAnnouncement() async {
    final item = await AirmiusServicesScope.of(
      context,
    ).repositories.clubs.announcement(widget.clubId, widget.announcementId!);
    if (item.canRead && !item.readByMe && mounted) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _acknowledge(item);
      });
    }
    return item;
  }

  Future<void> _acknowledge(AirmiusClubAnnouncement item) async {
    if (_readAcknowledged) return;
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.clubs.acknowledgeAnnouncement(widget.clubId, item.id);
      if (mounted) setState(() => _readAcknowledged = true);
    } catch (_) {
      // The announcement stays readable; acknowledgment can be retried.
    }
  }

  Future<ClubSummary> _loadClub() async {
    final club = await AirmiusServicesScope.of(
      context,
    ).repositories.clubs.club(widget.clubId);
    return ClubSummary.fromAirmiusClub(club);
  }

  @override
  Widget build(BuildContext context) => widget.announcementId != null
      ? FutureBuilder<AirmiusClubAnnouncement>(
          future: _announcement,
          builder: (context, snapshot) {
            final scope = AirmiusScope.of(context);
            return Scaffold(
              appBar: AppBar(title: Text(scope.t('clubs.memberHome.news'))),
              body: snapshot.connectionState == ConnectionState.waiting
                  ? const Center(child: CircularProgressIndicator())
                  : snapshot.hasError || snapshot.data == null
                  ? Center(
                      child: Text(scope.t('clubs.announcements.loadError')),
                    )
                  : SingleChildScrollView(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: _AnnouncementCard(
                          item: snapshot.data!,
                          readByMe:
                              _readAcknowledged || snapshot.data!.readByMe,
                          reading: false,
                          onRead: () => _acknowledge(snapshot.data!),
                        ),
                      ),
                    ),
            );
          },
        )
      : FutureBuilder<ClubSummary>(
          future: _club,
          builder: (context, snapshot) {
            final scope = AirmiusScope.of(context);
            return Scaffold(
              appBar: AppBar(title: Text(scope.t('clubs.memberHome.news'))),
              body: snapshot.connectionState == ConnectionState.waiting
                  ? const Center(child: CircularProgressIndicator())
                  : snapshot.hasError || snapshot.data == null
                  ? PageFrame(
                      title: scope.t('clubs.memberHome.news'),
                      subtitle: scope.t('clubs.memberHome.newsSubtitle'),
                      child: AirmiusPanel(
                        child: Text(scope.t('clubs.announcements.loadError')),
                      ),
                    )
                  : SingleChildScrollView(
                      child: PageFrame(
                        title: snapshot.data!.name,
                        subtitle: scope.t('clubs.memberHome.newsSubtitle'),
                        child: ClubAnnouncementScreen(
                          club: snapshot.data!,
                          initialAnnouncementId: widget.announcementId,
                        ),
                      ),
                    ),
            );
          },
        );
}

class _AnnouncementCard extends StatelessWidget {
  const _AnnouncementCard({
    required this.item,
    required this.reading,
    required this.onRead,
    this.readByMe,
    this.onEdit,
    this.onPublish,
    this.onDelete,
  });
  final AirmiusClubAnnouncement item;
  final bool reading;
  final VoidCallback onRead;
  final bool? readByMe;
  final VoidCallback? onEdit;
  final VoidCallback? onPublish;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final isRead = readByMe ?? item.readByMe;
    final audience = item.audienceType == 'team'
        ? '${scope.t('clubs.announcements.team')}: ${item.teamName ?? '-'}'
        : scope.t('clubs.announcements.allMembers');
    return AirmiusPanel(
      borderColor: isRead
          ? airmiusBorderColor(context)
          : airmiusAccentColor(context).withValues(alpha: .55),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  item.title,
                  style: const TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              if (item.publicationStatus != 'published')
                Chip(
                  label: Text(switch (item.publicationStatus) {
                    'draft' => scope.t('clubs.announcements.draft'),
                    'withdrawn' => scope.t('clubs.announcements.withdrawn'),
                    'in_review' => scope.t('clubs.announcements.review'),
                    _ => scope.t('clubs.announcements.scheduled'),
                  }),
                )
              else if (item.canRead && !isRead)
                Chip(label: Text(scope.t('clubs.announcements.unread'))),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            item.body,
            style: TextStyle(color: airmiusMutedColor(context), height: 1.4),
          ),
          const SizedBox(height: 12),
          Text(
            '$audience · ${item.authorName ?? 'Airmius'}',
            style: TextStyle(color: airmiusMutedColor(context), fontSize: 12),
          ),
          if (item.canManage) ...[
            const SizedBox(height: 4),
            Text(
              scope
                  .t('clubs.announcements.readCount')
                  .replaceFirst('{count}', '${item.readCount}'),
              style: TextStyle(color: airmiusMutedColor(context), fontSize: 12),
            ),
          ],
          if (onEdit != null) ...[
            const SizedBox(height: 10),
            AirmiusButton(
              label: scope.t('clubs.announcements.edit'),
              icon: Icons.edit_outlined,
              secondary: true,
              onPressed: onEdit,
            ),
          ],
          if (onPublish != null) ...[
            const SizedBox(height: 8),
            AirmiusButton(
              label: scope.t('clubs.announcements.publish'),
              icon: Icons.publish_outlined,
              onPressed: onPublish,
            ),
          ],
          if (onDelete != null) ...[
            const SizedBox(height: 8),
            AirmiusButton(
              label: scope.t('common.delete'),
              icon: Icons.delete_outline,
              secondary: true,
              onPressed: onDelete,
            ),
          ],
          if (item.canRead && !isRead) ...[
            const SizedBox(height: 10),
            AirmiusButton(
              label: reading
                  ? scope.t('clubs.announcements.reading')
                  : scope.t('clubs.announcements.markRead'),
              icon: Icons.done_all_outlined,
              secondary: true,
              onPressed: reading ? null : onRead,
            ),
          ],
        ],
      ),
    );
  }
}

class _CreateAnnouncementDialog extends StatefulWidget {
  const _CreateAnnouncementDialog({
    required this.clubId,
    required this.clubName,
    required this.teams,
    required this.canPublish,
    this.existing,
  });
  final int clubId;
  final String clubName;
  final List<TeamSummary> teams;
  final bool canPublish;
  final AirmiusClubAnnouncement? existing;
  @override
  State<_CreateAnnouncementDialog> createState() =>
      _CreateAnnouncementDialogState();
}

class _CreateAnnouncementDialogState extends State<_CreateAnnouncementDialog> {
  final _formKey = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _body = TextEditingController();
  String _audience = 'all_members';
  int? _teamId;
  String _mode = 'now';
  DateTime? _publishAt;
  bool _generatingAiDraft = false;
  String _brief = '';
  String _tone = 'friendly';

  String _audienceLabel(AirmiusScope scope) {
    if (_audience != 'team') {
      return scope.t('clubs.announcements.allMembers');
    }
    for (final team in widget.teams) {
      if (team.id == _teamId) return team.name;
    }
    return scope.t('clubs.announcements.teamOnly');
  }

  Future<void> _generateAiDraft() async {
    final scope = AirmiusScope.of(context);
    var purpose = _brief;
    var tone = _tone;
    final request = await showDialog<JsonMap>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(scope.t('clubs.announcements.aiTitle')),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(scope.t('clubs.announcements.aiExplanation')),
                const SizedBox(height: 16),
                TextFormField(
                  initialValue: purpose,
                  onChanged: (value) => setDialogState(() => purpose = value),
                  autofocus: true,
                  minLines: 3,
                  maxLines: 6,
                  maxLength: 600,
                  decoration: InputDecoration(
                    labelText: scope.t('clubs.announcements.aiPurpose'),
                    hintText: scope.t('clubs.announcements.aiPurposeHint'),
                  ),
                ),
                DropdownButtonFormField<String>(
                  initialValue: tone,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: scope.t('clubs.announcements.aiTone'),
                  ),
                  items: [
                    for (final value in const ['friendly', 'formal', 'concise'])
                      DropdownMenuItem(
                        value: value,
                        child: Text(
                          scope.t('clubs.announcements.aiTone.$value'),
                        ),
                      ),
                  ],
                  onChanged: (value) =>
                      setDialogState(() => tone = value ?? 'friendly'),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(scope.t('clubs.announcements.cancel')),
            ),
            FilledButton.icon(
              onPressed: purpose.trim().isEmpty
                  ? null
                  : () => Navigator.pop(dialogContext, {
                      'purpose': purpose.trim(),
                      'tone': tone,
                    }),
              icon: const Icon(Icons.auto_awesome),
              label: Text(scope.t('clubs.announcements.aiGenerate')),
            ),
          ],
        ),
      ),
    );
    if (request == null || !mounted) return;
    _brief = request['purpose'] as String;
    _tone = request['tone'] as String;

    setState(() => _generatingAiDraft = true);
    try {
      final purposeText = '${request['purpose']}';
      final response = await AirmiusServicesScope.of(context)
          .clientForSession(AirmiusServicesScope.of(context).authState.session)
          .generateCommunicationDraft({
            'type': 'message',
            'club_id': widget.clubId,
            if (_audience == 'team') 'team_id': _teamId,
            'tone': request['tone'],
            'audience': _audienceLabel(scope),
            'purpose': purposeText,
            'locale': scope.language.code.toLowerCase(),
            'channel': 'in_app',
            'instructions': scope.t('clubs.announcements.aiInstructions'),
            'source_context': [
              {
                'label': 'Club name',
                'reference': 'current-club-name',
                'excerpt': widget.clubName,
              },
              {
                'label': scope.t('clubs.announcements.aiSourceLabel'),
                'reference': 'user-provided-announcement-brief',
                'excerpt': purposeText,
              },
            ],
          });
      if (!mounted || ModalRoute.of(context)?.isCurrent != true) return;
      final data = response['data'];
      if (data is! JsonMap) throw const FormatException();
      String resolve(dynamic text) => text is String
          ? resolveAnnouncementClubName(text.trim(), widget.clubName)
          : '';
      final subject = resolve(data['subject']);
      final body = resolve(data['body']);
      if (subject.isEmpty ||
          body.isEmpty ||
          subject.length > 160 ||
          body.length > 10000) {
        throw const FormatException();
      }
      setState(() => _generatingAiDraft = false);
      final apply = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          scrollable: true,
          title: Text(scope.t('clubs.announcements.aiReview')),
          content: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(subject, style: Theme.of(dialog).textTheme.titleMedium),
              const SizedBox(height: 8),
              Text(body),
              for (final group in [data['warnings'], data['assumptions']])
                if (group is List)
                  for (final note in group.whereType<String>())
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(note),
                    ),
              const SizedBox(height: 12),
              Text(scope.t('clubs.announcements.aiReplace')),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(scope.t('clubs.announcements.aiDismiss')),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: Text(scope.t('clubs.announcements.aiApply')),
            ),
          ],
        ),
      );
      if (!mounted || apply != true) return;
      _title.text = subject;
      _body.text = body;
      setState(() => _mode = 'draft');
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(scope.t('clubs.announcements.aiReady'))),
      );
    } on FormatException {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(scope.t('clubs.announcements.aiInvalidResponse')),
          ),
        );
      }
    } on AirmiusApiException {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(scope.t('clubs.announcements.aiError'))),
        );
      }
    } finally {
      if (mounted && _generatingAiDraft) {
        setState(() => _generatingAiDraft = false);
      }
    }
  }

  @override
  void initState() {
    super.initState();
    final existing = widget.existing;
    if (!widget.canPublish) _mode = 'draft';
    if (existing != null) {
      _title.text = existing.title;
      _body.text = existing.body;
      _audience = existing.audienceType;
      _teamId = existing.teamId;
      _mode = widget.canPublish && existing.publicationStatus == 'scheduled'
          ? 'schedule'
          : 'draft';
      _publishAt = existing.publicationStatus == 'scheduled'
          ? existing.publishedAt?.toLocal()
          : null;
    }
  }

  Future<void> _chooseSchedule() async {
    final date = await showDatePicker(
      context: context,
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 365)),
      initialDate: _publishAt ?? DateTime.now().add(const Duration(days: 1)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(
        _publishAt ?? DateTime.now().add(const Duration(hours: 1)),
      ),
    );
    if (time == null || !mounted) return;
    setState(
      () => _publishAt = DateTime(
        date.year,
        date.month,
        date.day,
        time.hour,
        time.minute,
      ),
    );
  }

  @override
  void dispose() {
    _title.dispose();
    _body.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    return AlertDialog(
      title: Text(scope.t('clubs.announcements.createTitle')),
      content: SingleChildScrollView(
        child: AirmiusForm(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                controller: _title,
                maxLength: 160,
                validator: (value) => value == null || value.trim().isEmpty
                    ? scope.t('clubs.announcements.required')
                    : null,
                decoration: InputDecoration(
                  labelText: scope.t('clubs.announcements.title'),
                ),
              ),
              TextFormField(
                controller: _body,
                minLines: 4,
                maxLines: 8,
                maxLength: 10000,
                validator: (value) => value == null || value.trim().isEmpty
                    ? scope.t('clubs.announcements.required')
                    : null,
                decoration: InputDecoration(
                  labelText: scope.t('clubs.announcements.body'),
                ),
              ),
              DropdownButtonFormField<String>(
                isExpanded: true,
                initialValue: _audience,
                decoration: InputDecoration(
                  labelText: scope.t('clubs.announcements.audience'),
                ),
                items: [
                  DropdownMenuItem(
                    value: 'all_members',
                    child: Text(
                      scope.t('clubs.announcements.allMembers'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (widget.teams.isNotEmpty)
                    DropdownMenuItem(
                      value: 'team',
                      child: Text(scope.t('clubs.announcements.teamOnly')),
                    ),
                ],
                onChanged: _generatingAiDraft
                    ? null
                    : (value) => setState(() {
                        _audience = value ?? 'all_members';
                        if (_audience != 'team') _teamId = null;
                      }),
              ),
              if (_audience == 'team')
                DropdownButtonFormField<int>(
                  isExpanded: true,
                  initialValue: _teamId,
                  decoration: InputDecoration(
                    labelText: scope.t('clubs.announcements.team'),
                  ),
                  items: [
                    for (final team in widget.teams)
                      DropdownMenuItem(
                        value: team.id,
                        child: Text(team.name, overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  validator: (value) => value == null
                      ? scope.t('clubs.announcements.required')
                      : null,
                  onChanged: _generatingAiDraft
                      ? null
                      : (value) => setState(() => _teamId = value),
                ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: OutlinedButton.icon(
                  onPressed:
                      _generatingAiDraft ||
                          (_audience == 'team' && _teamId == null)
                      ? null
                      : _generateAiDraft,
                  icon: _generatingAiDraft
                      ? const SizedBox.square(
                          dimension: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.auto_awesome),
                  label: Text(
                    _generatingAiDraft
                        ? scope.t('clubs.announcements.aiGenerating')
                        : scope.t('clubs.announcements.aiAction'),
                  ),
                ),
              ),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                isExpanded: true,
                key: ValueKey(_mode),
                initialValue: _mode,
                decoration: InputDecoration(
                  labelText: scope.t('clubs.announcements.publication'),
                ),
                items: [
                  if (widget.canPublish)
                    DropdownMenuItem(
                      value: 'now',
                      child: Text(
                        scope.t('clubs.announcements.publishNow'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  DropdownMenuItem(
                    value: 'draft',
                    child: Text(
                      scope.t('clubs.announcements.saveDraft'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (widget.canPublish)
                    DropdownMenuItem(
                      value: 'schedule',
                      child: Text(
                        scope.t('clubs.announcements.schedule'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: (value) => setState(() => _mode = value ?? 'now'),
              ),
              if (_mode == 'schedule')
                TextButton.icon(
                  onPressed: _chooseSchedule,
                  icon: const Icon(Icons.schedule),
                  label: Text(
                    _publishAt == null
                        ? scope.t('clubs.announcements.chooseTime')
                        : '${_publishAt!.day}.${_publishAt!.month}.${_publishAt!.year} · ${TimeOfDay.fromDateTime(_publishAt!).format(context)}',
                  ),
                ),
              Text(
                scope.t('clubs.announcements.deliveryHint'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton.icon(
                  onPressed: () {
                    if (!(_formKey.currentState?.validate() ?? false)) return;
                    showDialog<void>(
                      context: context,
                      builder: (_) => AlertDialog(
                        title: Text(
                          resolveAnnouncementClubName(
                            _title.text.trim(),
                            widget.clubName,
                          ),
                        ),
                        content: SingleChildScrollView(
                          child: Text(
                            resolveAnnouncementClubName(
                              _body.text.trim(),
                              widget.clubName,
                            ),
                          ),
                        ),
                        actions: [
                          TextButton(
                            onPressed: () => Navigator.pop(context),
                            child: Text(scope.t('clubs.announcements.back')),
                          ),
                        ],
                      ),
                    );
                  },
                  icon: const Icon(Icons.visibility_outlined),
                  label: Text(scope.t('clubs.announcements.preview')),
                ),
              ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(scope.t('clubs.announcements.cancel')),
        ),
        FilledButton(
          onPressed: _generatingAiDraft
              ? null
              : () async {
                  if (!(_formKey.currentState?.validate() ?? false)) return;
                  if (_mode == 'schedule' &&
                      (_publishAt == null ||
                          !_publishAt!.isAfter(DateTime.now()))) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        content: Text(
                          scope.t('clubs.announcements.invalidTime'),
                        ),
                      ),
                    );
                    return;
                  }
                  if (_mode == 'now') {
                    final confirmed = await showDialog<bool>(
                      context: context,
                      builder: (dialogContext) => AlertDialog(
                        title: Text(
                          scope.t('clubs.announcements.confirmPublishTitle'),
                        ),
                        content: Text(
                          _audience == 'team'
                              ? scope.t(
                                  'clubs.announcements.confirmTeamPublish',
                                )
                              : scope.t(
                                  'clubs.announcements.confirmAllPublish',
                                ),
                        ),
                        actions: [
                          TextButton(
                            onPressed: () =>
                                Navigator.pop(dialogContext, false),
                            child: Text(scope.t('clubs.announcements.cancel')),
                          ),
                          FilledButton(
                            onPressed: () => Navigator.pop(dialogContext, true),
                            child: Text(scope.t('clubs.announcements.publish')),
                          ),
                        ],
                      ),
                    );
                    if (confirmed != true || !context.mounted) return;
                  }
                  Navigator.pop(context, {
                    'title': resolveAnnouncementClubName(
                      _title.text.trim(),
                      widget.clubName,
                    ),
                    'body': resolveAnnouncementClubName(
                      _body.text.trim(),
                      widget.clubName,
                    ),
                    'audience_type': _audience,
                    if (_teamId != null) 'team_id': _teamId,
                    'publication_mode': _mode,
                    if (_mode == 'schedule')
                      'publish_at': _publishAt!.toUtc().toIso8601String(),
                  });
                },
          child: Text(
            _mode == 'draft'
                ? scope.t('clubs.announcements.saveDraft')
                : _mode == 'schedule'
                ? scope.t('clubs.announcements.schedule')
                : scope.t('clubs.announcements.publish'),
          ),
        ),
      ],
    );
  }
}
