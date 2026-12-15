import 'dart:async';

import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../models/club_summary.dart';
import '../navigation/airmius_module_destination.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/saved_view_chip.dart';
import '../widgets/search_session_route.dart';
import 'clubs_screen.dart';
import 'club_membership_management_screen.dart';
import 'file_preview_screen.dart';
import 'lesson_detail_screen.dart';
import 'marketplace_screen.dart';
import 'search_operations_screen.dart';
import 'team_detail_screen.dart';
import 'training_event_detail_screen.dart';
import 'user_profile_detail_screen.dart';

class GlobalSearchScreen extends StatelessWidget {
  const GlobalSearchScreen({super.key, this.clubsAndTeamsOnly = false});

  final bool clubsAndTeamsOnly;

  @override
  Widget build(BuildContext context) {
    final auth = AirmiusServicesScope.of(context).authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        final session = auth.session;
        if (session == null && auth.phase != AirmiusAuthPhase.booting) {
          return const SizedBox.shrink();
        }
        return _SessionSearch(
          key: ValueKey((session ?? auth, clubsAndTeamsOnly)),
          clubsAndTeamsOnly: clubsAndTeamsOnly,
          isCurrent: () => identical(auth.session, session),
        );
      },
    );
  }
}

class _SessionSearch extends StatefulWidget {
  const _SessionSearch({
    required super.key,
    required this.clubsAndTeamsOnly,
    required this.isCurrent,
  });
  final bool clubsAndTeamsOnly;
  final bool Function() isCurrent;
  @override
  State<_SessionSearch> createState() => _GlobalSearchScreenState();
}

class _GlobalSearchScreenState extends State<_SessionSearch> {
  bool get _active => mounted && widget.isCurrent();
  final TextEditingController _queryController = TextEditingController();
  String _query = '';
  String _filter = 'all';
  static const _empty = AsyncSnapshot<List<AirmiusSearchResult>>.withData(
    ConnectionState.done,
    [],
  );
  var _results = _empty;
  Timer? _searchDebounce;
  int _searchSequence = 0;
  bool _savedViewsLoaded = false;
  bool _savedViewsLoading = false;
  bool _savingView = false;
  String? _savedViewsError;
  List<AirmiusSavedView> _savedViews = const [];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_savedViewsLoaded && !widget.clubsAndTeamsOnly) {
      _savedViewsLoaded = true;
      _loadSavedViews();
    }
  }

  Future<void> _loadSavedViews() async {
    if (!_active) return;
    setState(() {
      _savedViewsLoading = true;
      _savedViewsError = null;
    });
    try {
      final views = await AirmiusServicesScope.of(
        context,
      ).repositories.search.savedViews();
      if (_active) setState(() => _savedViews = views);
    } on AirmiusApiException catch (error) {
      if (_active) setState(() => _savedViewsError = error.userMessage);
    } finally {
      if (_active) setState(() => _savedViewsLoading = false);
    }
  }

  void _setQuery(String value) {
    if (!_active) return;
    _searchSequence++;
    _searchDebounce?.cancel();
    setState(() {
      _query = value;
      _results = _empty;
    });

    if (value.trim().length < 2) return;

    _searchDebounce = Timer(const Duration(milliseconds: 320), _reload);
  }

  Future<void> _reload() async {
    if (!_active) return;
    _searchDebounce?.cancel();
    final trimmed = _query.trim();
    if (trimmed.length < 2) return;
    final sequence = ++_searchSequence;
    final repository = AirmiusServicesScope.of(context).repositories.search;
    setState(() => _results = const AsyncSnapshot.waiting());
    // An offline failure can arrive before the next build. Observe it now.
    try {
      final page = await repository.search(query: trimmed);
      if (!_active || sequence != _searchSequence) return;
      setState(
        () =>
            _results = AsyncSnapshot.withData(ConnectionState.done, page.items),
      );
    } catch (error) {
      if (!_active || sequence != _searchSequence) return;
      setState(
        () => _results = AsyncSnapshot.withError(ConnectionState.done, error),
      );
    }
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchSequence++;
    _queryController.dispose();
    super.dispose();
  }

  void _applySavedView(AirmiusSavedView view) {
    final query = view.configuration['query']?.toString() ?? '';
    final rawTypes = view.configuration['types'];
    final types = rawTypes is List
        ? rawTypes.map((item) => item.toString()).toList()
        : const <String>[];
    final filter = types.length == 1 ? _typeKey(types.first) : 'all';
    _queryController.text = query;
    setState(() => _filter = filter);
    _setQuery(query);
  }

  Future<void> _saveCurrentView() async {
    if (!_active || _savingView) return;
    final scope = AirmiusScope.of(context);
    var draft = '';
    final name = await pushSearchRoute(
      context,
      DialogRoute<String>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text(scope.t('search.savedViews.save')),
          content: TextField(
            onChanged: (value) => draft = value,
            autofocus: true,
            maxLength: 80,
            decoration: InputDecoration(
              labelText: scope.t('search.savedViews.name'),
            ),
            onSubmitted: (value) => Navigator.pop(dialogContext, value.trim()),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(scope.t('common.cancel')),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, draft.trim()),
              child: Text(scope.t('common.save')),
            ),
          ],
        ),
      ),
    );
    if (name == null || name.isEmpty || !mounted || !widget.isCurrent()) return;

    setState(() => _savingView = true);
    try {
      final view = await AirmiusServicesScope.of(context).repositories.search
          .createSavedView(
            name: name,
            configuration: {
              'query': _query.trim(),
              'types': _filter == 'all'
                  ? <String>[]
                  : <String>[_filter == 'person' ? 'user' : _filter],
            },
          );
      if (_active) setState(() => _savedViews = [view, ..._savedViews]);
    } on AirmiusApiException catch (error) {
      if (mounted && widget.isCurrent()) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
    } finally {
      if (_active) setState(() => _savingView = false);
    }
  }

  Future<void> _deleteSavedView(AirmiusSavedView view) async {
    if (!_active) return;
    final services = AirmiusServicesScope.of(context);
    if (services.isOffline) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('common.errorDetails')),
        ),
      );
      return;
    }
    try {
      await services.repositories.search.deleteSavedView(view.id);
      if (_active) {
        setState(
          () => _savedViews = _savedViews
              .where((candidate) => candidate.id != view.id)
              .toList(),
        );
      }
    } on AirmiusApiException catch (error) {
      if (mounted && widget.isCurrent()) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final theme = Theme.of(context);
    final accent = theme.colorScheme.primary;
    final onAccent = theme.colorScheme.onPrimary;

    return Scaffold(
      floatingActionButton: widget.clubsAndTeamsOnly
          ? null
          : FloatingActionButton.extended(
              backgroundColor: accent,
              foregroundColor: onAccent,
              icon: Icon(Icons.manage_search_outlined),
              label: Text(
                scope.t('search.ops'),
                style: TextStyle(fontWeight: FontWeight.w900),
              ),
              onPressed: () => _push(
                MaterialPageRoute(
                  builder: (_) => const SearchOperationsScreen(),
                ),
              ),
            ),
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            airmiusSurfaceColor(context),
        surfaceTintColor: Colors.transparent,
        title: Text(
          scope.t(
            widget.clubsAndTeamsOnly ? 'clubs.searchTitle' : 'search.title',
          ),
          style: TextStyle(fontWeight: FontWeight.w900),
        ),
      ),
      body: PageFrame(
        title: scope.t(
          widget.clubsAndTeamsOnly ? 'clubs.searchTitle' : 'search.title',
        ),
        subtitle: scope.t(
          widget.clubsAndTeamsOnly ? 'clubs.searchSubtitle' : 'search.subtitle',
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SearchBox(
              controller: _queryController,
              hint: scope.t(
                widget.clubsAndTeamsOnly ? 'clubs.searchPlaceholder' : 'search',
              ),
              onChanged: _setQuery,
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final filter
                    in (widget.clubsAndTeamsOnly
                        ? const ['all', 'team', 'club']
                        : const [
                            'all',
                            'person',
                            'team',
                            'club',
                            'event',
                            'course',
                            'product',
                            'file',
                            'invoice',
                            'module',
                          ]))
                  ChoiceChip(
                    selected: _filter == filter,
                    label: Text(scope.t('search.filter.$filter')),
                    onSelected: (_) => setState(() => _filter = filter),
                    selectedColor: accent.withValues(alpha: 0.22),
                    backgroundColor: airmiusSurfaceSoftColor(context),
                    side: BorderSide(
                      color: _filter == filter
                          ? accent
                          : airmiusBorderColor(context),
                    ),
                    labelStyle: TextStyle(
                      color: _filter == filter
                          ? accent
                          : airmiusMutedColor(context),
                      fontWeight: FontWeight.w900,
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 14),
            if (!widget.clubsAndTeamsOnly) ...[
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    scope.t('search.savedViews.title'),
                    style: TextStyle(
                      color: airmiusTextColor(context),
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  TextButton.icon(
                    onPressed:
                        _savedViewsLoading ||
                            _savingView ||
                            _savedViewsError != null
                        ? null
                        : _saveCurrentView,
                    icon: const Icon(Icons.bookmark_add_outlined),
                    label: Text(scope.t('search.savedViews.save')),
                  ),
                ],
              ),
              if (_savedViewsLoading || _savingView)
                const LinearProgressIndicator()
              else if (_savedViewsError != null)
                Column(
                  children: [
                    Semantics(liveRegion: true, child: Text(_savedViewsError!)),
                    TextButton.icon(
                      onPressed: _loadSavedViews,
                      icon: const Icon(Icons.refresh_outlined),
                      label: Text(scope.t('search.retry')),
                    ),
                  ],
                )
              else if (_savedViews.isEmpty)
                Text(
                  scope.t('search.savedViews.empty'),
                  style: TextStyle(color: airmiusMutedColor(context)),
                )
              else
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: _savedViews
                      .map(
                        (view) => SavedViewChip(
                          view: view,
                          onPressed: () => _applySavedView(view),
                          onRenamed: (changed) => setState(() {
                            _savedViews = _savedViews
                                .map(
                                  (item) =>
                                      item.id == changed.id ? changed : item,
                                )
                                .toList();
                          }),
                          onDeleted: () => _deleteSavedView(view),
                        ),
                      )
                      .toList(),
                ),
              const SizedBox(height: 14),
            ],
            Builder(
              builder: (context) {
                final snapshot = _results;
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return AirmiusPanel(
                    child: Padding(
                      padding: const EdgeInsets.all(18),
                      child: Center(
                        child: Text(
                          scope.t('search.loading'),
                          style: TextStyle(color: airmiusMutedColor(context)),
                        ),
                      ),
                    ),
                  );
                }
                if (snapshot.hasError) {
                  return AirmiusPanel(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Eyebrow(scope.t('search.apiError')),
                        const SizedBox(height: 8),
                        Text(
                          snapshot.error is AirmiusApiException
                              ? (snapshot.error! as AirmiusApiException)
                                    .userMessage
                              : scope.t('common.errorDetails'),
                          style: TextStyle(color: airmiusMutedColor(context)),
                        ),
                        const SizedBox(height: 12),
                        AirmiusButton(
                          label: scope.t('search.retry'),
                          icon: Icons.refresh_outlined,
                          onPressed: _reload,
                        ),
                      ],
                    ),
                  );
                }

                final results = snapshot.data ?? const <AirmiusSearchResult>[];
                final items = results
                    .where(
                      (item) =>
                          (!widget.clubsAndTeamsOnly ||
                              _typeKey(item.type) == 'club' ||
                              _typeKey(item.type) == 'team') &&
                          (_filter == 'all' || _typeKey(item.type) == _filter),
                    )
                    .toList();
                final clubCount = results
                    .where((item) => _typeKey(item.type) == 'club')
                    .length;
                final personCount = results
                    .where((item) => _typeKey(item.type) == 'person')
                    .length;
                final teamCount = results
                    .where((item) => _typeKey(item.type) == 'team')
                    .length;

                if (widget.clubsAndTeamsOnly && _query.trim().length < 2) {
                  return AirmiusPanel(
                    child: Padding(
                      padding: const EdgeInsets.all(18),
                      child: Text(
                        scope.t('clubs.searchHint'),
                        style: TextStyle(color: airmiusMutedColor(context)),
                      ),
                    ),
                  );
                }

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: MetricCard(
                            value: '$clubCount',
                            label: scope.t('search.clubs'),
                          ),
                        ),
                        if (!widget.clubsAndTeamsOnly) ...[
                          const SizedBox(width: 10),
                          Expanded(
                            child: MetricCard(
                              value: '$personCount',
                              label: scope.t('search.people'),
                            ),
                          ),
                        ],
                        const SizedBox(width: 10),
                        Expanded(
                          child: MetricCard(
                            value: '$teamCount',
                            label: scope.t('search.teams'),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 14),
                    if (items.isEmpty)
                      AirmiusPanel(
                        child: Padding(
                          padding: const EdgeInsets.all(18),
                          child: Center(
                            child: Text(
                              scope.t('search.empty'),
                              style: TextStyle(
                                color: airmiusMutedColor(context),
                              ),
                            ),
                          ),
                        ),
                      )
                    else
                      for (final item in items) ...[
                        AirmiusPanel(
                          onTap: () => _openResult(item),
                          child: Row(
                            children: [
                              AirmiusAvatar(
                                item.title,
                                imageUrl: _resultImageUrl(item),
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      item.title,
                                      style: TextStyle(
                                        color: airmiusTextColor(context),
                                        fontSize: 17,
                                        fontWeight: FontWeight.w900,
                                      ),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      item.subtitle,
                                      style: TextStyle(
                                        color: airmiusMutedColor(context),
                                      ),
                                    ),
                                    const SizedBox(height: 8),
                                    StatusPill(
                                      scope.t(
                                        'search.filter.${_typeKey(item.type)}',
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              Icon(
                                Icons.chevron_right,
                                color: airmiusMutedColor(context),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _push(MaterialPageRoute<void> route) async {
    if (!_active || ModalRoute.of(context)?.isCurrent != true) return;
    // Access can change while a club, file or other detail is open. Do not
    // resurface the previous list when returning offline or after revocation.
    _searchDebounce?.cancel();
    _searchSequence++;
    setState(() {
      _results = _empty;
    });
    await pushSearchRoute(context, route);
    if (mounted &&
        widget.isCurrent() &&
        ModalRoute.of(context)?.isCurrent == true) {
      _reload();
    }
  }

  Future<void> _openResult(AirmiusSearchResult item) async {
    if (!_active || ModalRoute.of(context)?.isCurrent != true) return;
    final club = item.club;
    if (club != null) {
      await _push(
        MaterialPageRoute(
          builder: (_) => ClubProfileScreen(
            club: ClubSummary.fromAirmiusClub(club),
            requested: false,
            onRequest: (_) {},
            onWithdraw: (_) {},
          ),
        ),
      );
      return;
    }

    final type = _typeKey(item.type);
    if (type == 'module') {
      final destination = AirmiusModuleDestination.resolveKey(
        context,
        item.payload['module_key']?.toString() ?? '',
      );
      if (destination == null) return;

      await _push(MaterialPageRoute(builder: (_) => destination));
      return;
    }

    if (type == 'event') {
      final sequence = _searchSequence;
      bool current() =>
          _active &&
          sequence == _searchSequence &&
          ModalRoute.of(context)?.isCurrent == true;
      try {
        final event = await AirmiusServicesScope.of(
          context,
        ).repositories.events.event(item.id);
        if (!current() || event.id != item.id) return;
        await _push(
          MaterialPageRoute(
            builder: (_) => TrainingEventDetailScreen(
              event: event,
              fallbackBody: item.subtitle,
            ),
          ),
        );
      } on AirmiusApiException catch (error) {
        if (!mounted || !current()) return;
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
      return;
    }

    if (type == 'course') {
      await _push(
        MaterialPageRoute(
          builder: (_) =>
              LessonDetailScreen(courseId: item.id, initialTitle: item.title),
        ),
      );
      return;
    }

    if (type == 'product') {
      await _push(
        MaterialPageRoute(
          builder: (_) => MarketplaceScreen(
            initialQuery: item.title,
            initialProductId: item.id,
            initialProductTitle: item.title,
          ),
        ),
      );
      return;
    }

    if (type == 'file') {
      final fileUrl = item.payload['file_url']?.toString();
      await _push(
        MaterialPageRoute(
          builder: (_) => FilePreviewScreen(
            title: item.title,
            body: item.subtitle,
            status: item.payload['mime_type']?.toString() ?? 'Datei',
            icon: Icons.insert_drive_file_outlined,
            fileId: item.id,
            fileUrl: fileUrl,
          ),
        ),
      );
      return;
    }

    if (type == 'invoice') {
      final clubId = switch (item.payload['club_id']) {
        final int value => value,
        final num value => value.toInt(),
        final String value => int.tryParse(value),
        _ => null,
      };
      if (clubId == null) return;
      await _push(
        MaterialPageRoute(
          builder: (_) => ClubMembershipManagementScreen(
            initialClubId: clubId,
            initialInvoiceId: item.id,
            initialSection: 'payments',
          ),
        ),
      );
      return;
    }

    if (type == 'team') {
      final team = item.team;
      final teamId = team?.id == 0 ? item.id : team?.id;
      await _push(
        MaterialPageRoute(
          builder: (_) => TeamDetailScreen(
            title: team?.name ?? item.title,
            mode: 'Profil',
            teamId: teamId,
            team: team,
          ),
        ),
      );
      return;
    }

    final scope = AirmiusScope.of(context);
    await _push(
      MaterialPageRoute(
        builder: (_) => UserProfileDetailScreen(
          userId: item.id,
          name: item.title,
          body: item.subtitle,
          status: scope.t('search.filter.${_typeKey(item.type)}'),
          context: scope.t('search.context'),
          avatarUrl: item.imageUrl,
        ),
      ),
    );
  }

  String? _resultImageUrl(AirmiusSearchResult item) {
    if (item.imageUrl != null) return item.imageUrl;
    if (item.club != null) return item.club!.logoUrl;
    if (item.team != null) return item.team!.logoUrl;
    return null;
  }
}

String _typeKey(String rawType) {
  final type = rawType.toLowerCase();
  if (type.contains('club') || type.contains('verein')) return 'club';
  if (type.contains('team')) return 'team';
  if (type.contains('event') || type.contains('termin')) return 'event';
  if (type.contains('course') || type.contains('kurs')) return 'course';
  if (type.contains('product') || type.contains('produkt')) return 'product';
  if (type.contains('file') || type.contains('datei')) return 'file';
  if (type.contains('invoice') || type.contains('rechnung')) return 'invoice';
  if (type.contains('module') ||
      type.contains('function') ||
      type.contains('funktion') ||
      type.contains('وظيفة')) {
    return 'module';
  }
  return 'person';
}
