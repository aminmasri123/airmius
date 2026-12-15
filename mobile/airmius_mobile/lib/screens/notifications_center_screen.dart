import 'dart:async';
import 'package:flutter/material.dart';

import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_notification_sync.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../core/airmius_theme_mode_scope.dart';
import '../navigation/airmius_deep_link_navigator.dart';
import '../widgets/airmius_widgets.dart';
import 'file_manager_screen.dart';
import 'notification_detail_screen.dart';
import 'member_removal_screen.dart';
import 'notification_preferences_screen.dart';
import 'friends_social_graph_screen.dart';
import 'guardian_center_screen.dart';
import 'team_invitation_response_screen.dart';

class NotificationsCenterScreen extends StatelessWidget {
  const NotificationsCenterScreen({super.key, this.embedded = false});

  final bool embedded;

  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    return ListenableBuilder(
      listenable: services.authState,
      builder: (context, _) => _AccountNotifications(
        key: ObjectKey(AirmiusNotificationSync.of(services)),
        embedded: embedded,
      ),
    );
  }
}

class _AccountNotifications extends StatefulWidget {
  const _AccountNotifications({super.key, required this.embedded});

  final bool embedded;

  @override
  State<_AccountNotifications> createState() =>
      _NotificationsCenterScreenState();
}

class _NotificationsCenterScreenState extends State<_AccountNotifications> {
  AirmiusPage<AirmiusNotification>? _lastNotificationsPage;
  bool _markingAllRead = false;
  Future<AirmiusPage<AirmiusNotification>>? _notificationsFuture;
  int _revision = 0;
  int _page = 1;
  late final AirmiusNotificationSync _sync;
  bool _checkingPage = false;
  int _changesInFlight = 0;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_notificationsFuture == null) {
      _sync = AirmiusNotificationSync.of(AirmiusServicesScope.of(context))
        ..add(_onBadge);
    }
    _notificationsFuture ??= _loadNotifications();
  }

  @override
  void dispose() {
    _sync.remove(_onBadge);
    super.dispose();
  }

  void _onBadge(AirmiusPage<AirmiusNotification> page) {
    if (!mounted ||
        _markingAllRead ||
        _changesInFlight != 0 ||
        _lastNotificationsPage == null ||
        _lastNotificationsPage!.currentPage != _page) {
      return;
    }
    if (_page == 1) {
      setState(() => _lastNotificationsPage = page);
    } else if (!_checkingPage) {
      unawaited(_refreshOlderPage());
    }
  }

  Future<void> _refreshOlderPage() async {
    final revision = _revision;
    final syncRevision = _sync.revision;
    _checkingPage = true;
    try {
      final page = await AirmiusServicesScope.of(
        context,
      ).repositories.notifications.notifications(page: _page);
      if (!mounted || _revision != revision || _sync.revision != syncRevision) {
        return;
      }
      if (page.lastPage < _page) {
        _reload(page: page.lastPage > 0 ? page.lastPage : 1);
      } else {
        setState(() => _lastNotificationsPage = page);
      }
    } catch (_) {
      // The next badge request retries without interrupting an open list.
    } finally {
      _checkingPage = false;
    }
  }

  Future<AirmiusPage<AirmiusNotification>> _loadNotifications() async {
    final revision = ++_revision;
    final repository = AirmiusServicesScope.of(
      context,
    ).repositories.notifications;
    var page = await repository.notifications(page: _page);
    if (!mounted || revision != _revision) return page;
    if (page.items.isEmpty && _page > 1 && page.lastPage < _page) {
      _page = page.lastPage > 0 ? page.lastPage : 1;
      page = await repository.notifications(page: _page);
    }
    if (mounted && revision == _revision) _lastNotificationsPage = page;
    return page;
  }

  void _reload({int? page}) {
    if (!mounted) return;
    setState(() {
      if (page != null) _page = page;
      _notificationsFuture = _loadNotifications();
    });
  }

  Future<void> _refreshNotifications() async {
    _reload();
    await _notificationsFuture;
  }

  Future<void> _toggleNotificationReadState(
    AirmiusNotification notification,
  ) async {
    if (_markingAllRead) return;
    final revision = _revision;
    final repository = AirmiusServicesScope.of(
      context,
    ).repositories.notifications;
    _changesInFlight++;
    try {
      if (notification.unread) {
        await repository.markAsRead(notification.id);
      } else {
        await repository.markAsUnread(notification.id);
      }
      _sync.invalidate();
    } finally {
      _changesInFlight--;
    }
    final page = _lastNotificationsPage;
    if (!mounted || revision != _revision || page == null) return;
    setState(() {
      _lastNotificationsPage = AirmiusPage(
        items: [
          for (final item in page.items)
            item.id == notification.id
                ? item.copyWith(unread: !notification.unread)
                : item,
        ],
        currentPage: page.currentPage,
        lastPage: page.lastPage,
        unreadCount: page.unreadCount == null
            ? null
            : page.unreadCount! + (notification.unread ? -1 : 1),
      );
    });
  }

  Future<void> _markAllNotificationsRead() async {
    if (_markingAllRead) return;
    final page = _lastNotificationsPage;
    if (page == null) return;
    setState(() => _markingAllRead = true);
    final revision = _revision;
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.notifications.markAllAsRead();
      _sync.invalidate();
      if (!mounted || revision != _revision) return;
      setState(() {
        _lastNotificationsPage = AirmiusPage(
          items: page.items
              .map((item) => item.copyWith(unread: false))
              .toList(),
          currentPage: page.currentPage,
          lastPage: page.lastPage,
          unreadCount: 0,
        );
      });
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('notifications.error')),
        ),
      );
    } finally {
      if (mounted) setState(() => _markingAllRead = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final body = _buildNotifications(context);
    if (widget.embedded) return body;

    return Scaffold(
      backgroundColor: Theme.of(context).scaffoldBackgroundColor,
      appBar: AppBar(
        backgroundColor: _notificationHeader(context),
        foregroundColor: _notificationText(context),
        surfaceTintColor: Colors.transparent,
        title: Text(
          scope.t('notifications.title'),
          style: const TextStyle(fontWeight: FontWeight.w900),
        ),
      ),
      body: PageFrame(
        title: scope.t('notifications.title'),
        subtitle: scope.t('notifications.subtitle'),
        showHeader: false,
        onRefresh: _refreshNotifications,
        child: body,
      ),
    );
  }

  Widget _buildNotifications(BuildContext context) {
    final scope = AirmiusScope.of(context);
    return FutureBuilder<AirmiusPage<AirmiusNotification>>(
      future: _notificationsFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const _LoadingNotifications();
        }
        if (snapshot.hasError) {
          return _ErrorNotifications(onRetry: _reload);
        }

        final page = _lastNotificationsPage ?? snapshot.data;
        final items = page?.items ?? const <AirmiusNotification>[];
        final unread =
            page?.unreadCount ?? items.where((item) => item.unread).length;
        final pager = switch (scope.language) {
          AirmiusLanguage.de => ('Zurück', 'Weiter'),
          AirmiusLanguage.fr => ('Précédent', 'Suivant'),
          AirmiusLanguage.ar => ('السابق', 'التالي'),
          AirmiusLanguage.en => ('Previous', 'Next'),
        };

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (unread > 0) ...[
              AirmiusButton(
                label: scope.t('notifications.markAllRead'),
                icon: Icons.done_all_outlined,
                secondary: true,
                onPressed: _markingAllRead ? null : _markAllNotificationsRead,
              ),
              const SizedBox(height: 14),
            ],
            if (items.isEmpty)
              EmptyPanel(scope.t('notifications.empty'))
            else
              AirmiusPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final item in items) ...[
                      _NotificationLine(
                        key: ValueKey(item.id),
                        item: item,
                        onChanged: _reload,
                        onToggleReadState: _toggleNotificationReadState,
                      ),
                      const SizedBox(height: 10),
                    ],
                  ],
                ),
              ),
            if (page != null && page.lastPage > 1)
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  TextButton(
                    onPressed: _page > 1 && !_markingAllRead
                        ? () => _reload(page: _page - 1)
                        : null,
                    child: Text(pager.$1),
                  ),
                  Text(
                    '$_page / ${page.lastPage}',
                    textDirection: TextDirection.ltr,
                  ),
                  TextButton(
                    onPressed: _page < page.lastPage && !_markingAllRead
                        ? () => _reload(page: _page + 1)
                        : null,
                    child: Text(pager.$2),
                  ),
                ],
              ),
            const SizedBox(height: 14),
            AirmiusButton(
              label: scope.t('notificationSettings.channel.push'),
              icon: Icons.tune_outlined,
              secondary: true,
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const NotificationPreferencesScreen(),
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

AirmiusThemePalette _notificationPalette(BuildContext context) {
  try {
    return AirmiusThemeModeScope.of(context).palette;
  } on StateError {
    return Theme.of(context).brightness == Brightness.dark
        ? AirmiusThemePalette.dark
        : AirmiusThemePalette.air;
  }
}

bool _notificationDarkUi(BuildContext context) {
  try {
    final mode = AirmiusThemeModeScope.of(context).mode;
    return switch (mode) {
      ThemeMode.dark => true,
      ThemeMode.light => false,
      ThemeMode.system => Theme.of(context).brightness == Brightness.dark,
    };
  } on StateError {
    return Theme.of(context).brightness == Brightness.dark;
  }
}

Color _notificationAccent(BuildContext context) {
  return _notificationPalette(context).primary;
}

Color _notificationHeader(BuildContext context) {
  final palette = _notificationPalette(context);
  return _notificationDarkUi(context)
      ? palette.darkHeader
      : palette.lightSurface;
}

Color _notificationSurface(BuildContext context) {
  final palette = _notificationPalette(context);
  return _notificationDarkUi(context)
      ? palette.darkSurface
      : palette.lightSurface;
}

Color _notificationText(BuildContext context) {
  final palette = _notificationPalette(context);
  return _notificationDarkUi(context) ? AirmiusColors.text : palette.lightText;
}

Color _notificationMuted(BuildContext context) {
  final palette = _notificationPalette(context);
  return _notificationDarkUi(context)
      ? AirmiusColors.muted
      : palette.lightMutedText;
}

Color _notificationMutedSoft(BuildContext context) {
  return Color.lerp(
        _notificationMuted(context),
        _notificationSurface(context),
        _notificationDarkUi(context) ? 0.22 : 0.28,
      ) ??
      _notificationMuted(context);
}

Color _notificationBorder(BuildContext context) {
  final palette = _notificationPalette(context);
  return _notificationDarkUi(context)
      ? AirmiusColors.border
      : palette.lightBorder;
}

class _NotificationLine extends StatefulWidget {
  const _NotificationLine({
    super.key,
    required this.item,
    required this.onChanged,
    required this.onToggleReadState,
  });

  final AirmiusNotification item;
  final VoidCallback onChanged;
  final Future<void> Function(AirmiusNotification notification)
  onToggleReadState;

  @override
  State<_NotificationLine> createState() => _NotificationLineState();
}

class _NotificationLineState extends State<_NotificationLine> {
  bool _opening = false;
  bool _busy = false;

  Future<void> _toggleReadState() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await widget.onToggleReadState(widget.item);
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('notifications.error')),
        ),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _deleteNotification() async {
    if (_busy) return;
    final scope = AirmiusScope.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(scope.t('notifications.deleteTitle')),
        content: Text(scope.t('notifications.deleteConfirm')),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(scope.t('inventory.cancel')),
          ),
          FilledButton.icon(
            onPressed: () => Navigator.pop(dialogContext, true),
            icon: const Icon(Icons.delete_outline),
            label: Text(scope.t('notifications.delete')),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    setState(() => _busy = true);
    try {
      await AirmiusServicesScope.of(
        context,
      ).repositories.notifications.delete(widget.item.id);
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(scope.t('notifications.deleted'))));
      widget.onChanged();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(scope.t('notifications.error'))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _addToTodo() async {
    if (_busy) return;
    final scope = AirmiusScope.of(context);
    final services = AirmiusServicesScope.of(context);
    final client = services.clientForSession(services.authState.session);
    setState(() => _busy = true);
    try {
      final clubsResponse = await client.clubs(mine: true);
      final rawClubs = clubsResponse['data'];
      final clubs = rawClubs is List
          ? rawClubs.whereType<Map<String, dynamic>>().toList()
          : <Map<String, dynamic>>[];
      if (!mounted) return;

      final notificationClubId = _intFromDynamic(
        widget.item.data['club_id'] ??
            widget.item.data['organization_id'] ??
            widget.item.data['verein_id'],
      );
      var clubId =
          notificationClubId != null &&
              clubs.any(
                (club) => _intFromDynamic(club['id']) == notificationClubId,
              )
          ? notificationClubId
          : null;

      if (clubId == null && clubs.length == 1) {
        clubId = _intFromDynamic(clubs.first['id']);
      } else if (clubId == null && clubs.length > 1) {
        clubId = await showModalBottomSheet<int>(
          context: context,
          showDragHandle: true,
          backgroundColor: airmiusSurfaceColor(context),
          builder: (sheetContext) => SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(18, 4, 18, 18),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    scope.t('notifications.todoChooseClub'),
                    style: Theme.of(sheetContext).textTheme.titleLarge
                        ?.copyWith(fontWeight: FontWeight.w900),
                  ),
                  const SizedBox(height: 12),
                  for (final club in clubs)
                    ListTile(
                      leading: const Icon(Icons.apartment_outlined),
                      title: Text('${club['name'] ?? ''}'),
                      onTap: () => Navigator.pop(
                        sheetContext,
                        _intFromDynamic(club['id']),
                      ),
                    ),
                ],
              ),
            ),
          ),
        );
      }

      if (clubId == null) {
        if (mounted && clubs.isEmpty) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text(scope.t('notifications.todoNoClub'))),
          );
        }
        return;
      }

      final source = widget.item.actionUrl?.trim();
      await client.createClubTask(clubId, {
        'title': widget.item.title,
        'description': [
          widget.item.body,
          if (source != null && source.isNotEmpty) source,
        ].join('\n\n'),
        'status': 'open',
        'priority': 'normal',
        'visibility': 'personal',
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(scope.t('notifications.todoCreated'))),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(scope.t('notifications.todoFailed'))),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _handleAction(String action) async {
    switch (action) {
      case 'todo':
        await _addToTodo();
      case 'read' || 'unread':
        // The menu might still show a command that the other device has
        // already completed. Do not toggle back to the old state.
        if (widget.item.unread != (action == 'unread')) {
          await _toggleReadState();
        }
      case 'delete':
        await _deleteNotification();
    }
  }

  Future<void> _openNotification() async {
    if (_opening || _busy) return;
    setState(() => _opening = true);
    var notification = widget.item;
    try {
      if (notification.unread && !_isFileShareNotification(notification)) {
        await widget.onToggleReadState(notification);
        notification = notification.copyWith(unread: false);
      }
      if (!mounted) return;
      if (isRemovalObjectionNotification(notification.type)) {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => NotificationDetailScreen(
              notification: notification,
              typeLabel: _labelForType(
                AirmiusScope.of(context),
                notification.type,
              ),
              icon: _iconForType(notification.type),
              onChanged: widget.onChanged,
            ),
          ),
        );
        return;
      }
      final removalId = int.tryParse(
        '${notification.data['removal_id'] ?? ''}',
      );
      if (removalId != null || notification.type == 'club.member_removed') {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => MemberRemovalScreen(
              removalId: removalId,
              notificationId: removalId == null ? notification.id : null,
            ),
          ),
        );
        widget.onChanged();
        return;
      }
      if (notification.type == 'guardian.consent_requested') {
        await Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => const GuardianCenterScreen()),
        );
        widget.onChanged();
        return;
      }
      if (_isFileShareNotification(notification)) {
        await _openFileShareResponse(notification);
        return;
      }

      final teamInvitationId = _teamInvitationId(notification);
      if (teamInvitationId != null) {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => TeamInvitationResponseScreen(
              invitationId: teamInvitationId,
              notification: notification,
            ),
          ),
        );
        widget.onChanged();
        return;
      }

      if (_isFriendInvitationNotification(notification)) {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) =>
                const FriendsSocialGraphScreen(initialSection: 'received'),
          ),
        );
        widget.onChanged();
        return;
      }

      if (_isSportMatchingDecisionNotification(notification) &&
          notification.actionUrl != null &&
          notification.actionUrl!.isNotEmpty) {
        AirmiusDeepLinkNavigator.open(context, notification.actionUrl!);
        return;
      }

      if (_isMembershipRequestNotification(notification) &&
          notification.actionUrl != null &&
          notification.actionUrl!.isNotEmpty) {
        AirmiusDeepLinkNavigator.open(context, notification.actionUrl!);
        return;
      }

      if (notification.type == 'role.application_status_updated' ||
          notification.type == 'security.roles_changed') {
        await AirmiusServicesScope.of(context).authState.refreshUser();
        if (!mounted) return;
      }

      if (notificationHasContextTarget(notification.actionUrl)) {
        AirmiusDeepLinkNavigator.open(context, notification.actionUrl!);
        return;
      }

      await Navigator.push(
        context,
        MaterialPageRoute(
          builder: (_) => NotificationDetailScreen(
            notification: notification,
            typeLabel: _labelForType(
              AirmiusScope.of(context),
              notification.type,
            ),
            icon: _iconForType(notification.type),
            onChanged: widget.onChanged,
          ),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('notifications.error')),
        ),
      );
    } finally {
      if (mounted) setState(() => _opening = false);
    }
  }

  Future<void> _openFileShareResponse(AirmiusNotification notification) async {
    final scope = AirmiusScope.of(context);
    final fileId = _fileShareTargetFileId(notification);
    final accepted = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      backgroundColor: airmiusSurfaceColor(context),
      builder: (sheetContext) {
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(18, 8, 18, 18),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    CircleAvatar(
                      backgroundColor: airmiusAccentColor(
                        sheetContext,
                      ).withValues(alpha: 0.14),
                      child: Icon(
                        Icons.attach_file_outlined,
                        color: airmiusAccentColor(sheetContext),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            notification.title,
                            style: TextStyle(
                              color: airmiusTextColor(sheetContext),
                              fontWeight: FontWeight.w900,
                              fontSize: 18,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            notification.body,
                            style: TextStyle(
                              color: airmiusMutedColor(sheetContext),
                              height: 1.3,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 18),
                AirmiusButton(
                  label: scope.t('notifications.fileShareAccept'),
                  icon: Icons.check_circle_outline,
                  onPressed: () => Navigator.pop(sheetContext, true),
                ),
                const SizedBox(height: 10),
                AirmiusButton(
                  label: scope.t('notifications.fileShareDecline'),
                  icon: Icons.close_outlined,
                  secondary: true,
                  onPressed: fileId == null
                      ? null
                      : () => Navigator.pop(sheetContext, false),
                ),
              ],
            ),
          ),
        );
      },
    );

    if (accepted == null || !mounted) return;

    if (accepted) {
      await AirmiusServicesScope.of(
        context,
      ).repositories.notifications.markAsRead(notification.id);
      if (!mounted) return;
      await Navigator.push(
        context,
        MaterialPageRoute(
          builder: (_) => FileManagerScreen(
            initialScope: 'mine',
            initialSearch: _fileShareName(notification),
          ),
        ),
      );
      widget.onChanged();
      return;
    }

    if (fileId == null) return;
    try {
      final repositories = AirmiusServicesScope.of(context).repositories;
      await repositories.files.deleteFile(fileId);
      await repositories.notifications.delete(notification.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(scope.t('notifications.fileShareDeclined'))),
      );
      widget.onChanged();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(scope.t('notifications.error'))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final item = widget.item;
    final accent = _notificationAccent(context);
    final surface = _notificationSurface(context);
    final text = _notificationText(context);
    final muted = _notificationMuted(context);
    final mutedSoft = _notificationMutedSoft(context);
    final border = _notificationBorder(context);
    final unreadBackground =
        Color.lerp(
          surface,
          accent,
          _notificationDarkUi(context) ? 0.12 : 0.09,
        ) ??
        surface;
    return InkWell(
      onTap: _openNotification,
      borderRadius: BorderRadius.circular(14),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: item.unread ? unreadBackground : surface,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(
            color: item.unread ? accent.withValues(alpha: 0.45) : border,
          ),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Icon(_iconForType(item.type), color: item.unread ? accent : muted),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          item.title,
                          style: TextStyle(
                            color: text,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                      ),
                      Text(
                        _shortTime(item.timeLabel),
                        style: TextStyle(color: mutedSoft, fontSize: 12),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(item.body, style: TextStyle(color: muted, height: 1.3)),
                  const SizedBox(height: 8),
                  StatusPill(
                    _labelForType(scope, item.type),
                    color: item.unread ? accent : mutedSoft,
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            PopupMenuButton<String>(
              tooltip: scope.t('notifications.actions'),
              enabled: !_busy && !_opening,
              onSelected: _handleAction,
              itemBuilder: (_) => [
                PopupMenuItem(
                  value: 'todo',
                  child: ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.playlist_add_check_outlined),
                    title: Text(scope.t('notifications.addToTodo')),
                  ),
                ),
                PopupMenuItem(
                  value: item.unread ? 'read' : 'unread',
                  child: ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Icon(
                      item.unread
                          ? Icons.mark_email_read_outlined
                          : Icons.mark_email_unread_outlined,
                    ),
                    title: Text(
                      item.unread
                          ? scope.t('notifications.markRead')
                          : scope.t('notifications.markUnread'),
                    ),
                  ),
                ),
                PopupMenuItem(
                  value: 'delete',
                  child: ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.delete_outline),
                    title: Text(scope.t('notifications.delete')),
                  ),
                ),
              ],
              icon: Icon(Icons.more_vert, color: muted),
            ),
            Icon(Icons.chevron_right, color: muted, size: 20),
          ],
        ),
      ),
    );
  }
}

class _LoadingNotifications extends StatelessWidget {
  const _LoadingNotifications();

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final accent = _notificationAccent(context);
    final muted = _notificationMuted(context);
    return AirmiusPanel(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 20),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            SizedBox(
              width: 18,
              height: 18,
              child: CircularProgressIndicator(strokeWidth: 2, color: accent),
            ),
            const SizedBox(width: 12),
            Text(
              scope.t('status.loading'),
              style: TextStyle(color: muted, fontWeight: FontWeight.w800),
            ),
          ],
        ),
      ),
    );
  }
}

class _ErrorNotifications extends StatelessWidget {
  const _ErrorNotifications({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final text = _notificationText(context);
    return AirmiusPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Icon(Icons.error_outline, color: AirmiusColors.red, size: 34),
          const SizedBox(height: 10),
          Text(
            scope.t('notifications.error'),
            textAlign: TextAlign.center,
            style: TextStyle(color: text, fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 12),
          AirmiusButton(
            label: scope.t('notifications.retry'),
            icon: Icons.refresh_outlined,
            onPressed: onRetry,
            secondary: true,
          ),
        ],
      ),
    );
  }
}

Map<String, String> _filters(AirmiusScope scope) => {
  'all': scope.t('notifications.all'),
  'learning': scope.t('learning.myCourses'),
  'ride': scope.t('rides.title'),
  'club': scope.t('messages.club'),
  'chat': scope.t('messages.chat'),
  'payment': scope.t('notifications.payment'),
  'system': scope.t('notifications.system'),
};

String _typeKey(String rawType) {
  final type = rawType.toLowerCase();
  if (type.startsWith('learning.')) return 'learning';
  if (type.startsWith('ride.')) return 'ride';
  if (type.contains('club') ||
      type.contains('verein') ||
      type.contains('membership') ||
      type.contains('request')) {
    return 'club';
  }
  if (type.contains('chat') || type.contains('message')) return 'chat';
  if (type.contains('payment') ||
      type.contains('billing') ||
      type.contains('zahlung') ||
      type.contains('invoice') ||
      type.contains('commerce') ||
      type.contains('marketplace')) {
    return 'payment';
  }
  return 'system';
}

String _labelForType(AirmiusScope scope, String rawType) {
  return _filters(scope)[_typeKey(rawType)] ?? scope.t('notifications.system');
}

bool _isMembershipRequestNotification(AirmiusNotification notification) {
  return notification.type == 'club.membership_request_created' ||
      notification.type == 'club.membership_request_withdrawn' ||
      notification.type == 'club.membership_request_approved' ||
      notification.type == 'club.membership_request_declined';
}

int? _teamInvitationId(AirmiusNotification notification) {
  final type = notification.type.toLowerCase();
  final explicitId = _intFromDynamic(
    notification.data['invitation_id'] ??
        notification.data['team_invitation_id'],
  );
  final isTeamInvitation =
      type.startsWith('team.') &&
      (type.contains('invite') ||
          type.contains('invitation') ||
          type.contains('trainer'));
  if (explicitId != null && isTeamInvitation) {
    return explicitId;
  }

  final actionUrl = notification.actionUrl;
  if (actionUrl == null || actionUrl.isEmpty) return null;

  final match = RegExp(
    r'(?:team_invitation(?:_id)?|team-invitations)[=/]([0-9]+)',
  ).firstMatch(actionUrl);
  return match == null ? null : int.tryParse(match.group(1) ?? '');
}

bool _isFriendInvitationNotification(AirmiusNotification notification) {
  final type = notification.type.toLowerCase();
  return (type == 'friend.invite' ||
          type == 'friend.request' ||
          type == 'friend.requested') &&
      _intFromDynamic(notification.data['invitation_id']) != null;
}

bool _isSportMatchingDecisionNotification(AirmiusNotification notification) {
  return notification.type == 'sport_matching.decision' &&
      _intFromDynamic(notification.data['conversation_id']) != null;
}

bool _isFileShareNotification(AirmiusNotification notification) {
  return notification.type.toLowerCase() == 'file.shared' &&
      _fileShareTargetFileId(notification) != null;
}

int? _fileShareTargetFileId(AirmiusNotification notification) {
  return _intFromDynamic(
    notification.data['target_file_id'] ?? notification.data['file_id'],
  );
}

String _fileShareName(AirmiusNotification notification) {
  final raw =
      notification.data['file_name'] ?? notification.data['display_name'];
  if (raw is String && raw.trim().isNotEmpty) return raw.trim();
  final match = RegExp(r'„([^“]+)”').firstMatch(notification.body);
  return match?.group(1)?.trim() ?? '';
}

int? _intFromDynamic(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value');
}

IconData _iconForType(String rawType) {
  final type = _typeKey(rawType);
  if (type == 'learning') return Icons.school_outlined;
  if (type == 'club') return Icons.assignment_ind_outlined;
  if (type == 'chat') return Icons.chat_bubble_outline;
  if (type == 'payment') return Icons.payments_outlined;
  return Icons.notifications_outlined;
}

String _shortTime(String value) {
  final date = DateTime.tryParse(value);
  if (date == null) return value;
  final hour = date.hour.toString().padLeft(2, '0');
  final minute = date.minute.toString().padLeft(2, '0');
  return '$hour:$minute';
}
