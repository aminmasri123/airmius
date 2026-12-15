import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';

import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/airmius_ad_slot.dart';
import 'sponsor_management_screen.dart';
import 'sponsor_application_screen.dart';
import 'sponsor_discovery_detail_screen.dart';

class SponsorsCenterScreen extends StatefulWidget {
  const SponsorsCenterScreen({super.key, this.initialSponsorId});

  final int? initialSponsorId;

  @override
  State<SponsorsCenterScreen> createState() => _SponsorsCenterScreenState();
}

class _SponsorsCenterScreenState extends State<SponsorsCenterScreen> {
  Future<JsonMap>? _future;
  int _adRevision = 0;
  String _scope = 'all';
  String _query = '';
  String _country = 'all';
  String _region = 'all';
  int? _nearbyClubId;
  bool _openedInitialSponsor = false;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String t(String key) => AirmiusScope.of(context).t(key);

  String _tx(String de, String en) =>
      Localizations.localeOf(context).languageCode == 'de' ? de : en;

  bool get _canManage {
    final user = AirmiusServicesScope.of(context).authState.user;
    return user?.can('finance.edit') == true ||
        user?.can('system.manage') == true ||
        user?.hasAnyRole(const [
              'club_owner',
              'club_admin',
              'club_manager',
              'academy_manager',
              'financial_controller',
              'super_admin',
              'admin',
            ]) ==
            true;
  }

  bool get _isSponsorAccount =>
      AirmiusServicesScope.of(
        context,
      ).authState.user?.hasAnyRole(const ['sponsor', 'sponsor_manager']) ==
      true;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  Future<JsonMap> _load() async {
    final authenticated = AirmiusServicesScope.of(
      context,
    ).authState.isAuthenticated;
    final public = await _client.publicSponsors();
    if (!authenticated) return public;
    final inquiries = await _client.sponsorInquiries();
    return {...public, 'inquiries': inquiries};
  }

  void _reload() {
    setState(() {
      _adRevision++;
      _future = _load();
    });
  }

  Future<void> _openSponsor(
    JsonMap sponsor,
    List<JsonMap> clubs,
    List<JsonMap> outgoing,
  ) async {
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => SponsorDiscoveryDetailScreen(
          sponsor: sponsor,
          clubs: clubs,
          outgoing: outgoing,
        ),
      ),
    );
    if (mounted) _reload();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            Theme.of(context).colorScheme.surface,
        surfaceTintColor: Colors.transparent,
        title: Text(
          t('sponsors.title'),
          style: const TextStyle(fontWeight: FontWeight.w900),
        ),
        actions: [
          if (_canManage)
            IconButton(
              tooltip: t('sponsorAdmin.open'),
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const SponsorManagementScreen(),
                ),
              ).then((_) => _reload()),
              icon: const Icon(Icons.manage_accounts_outlined),
            ),
          IconButton(
            tooltip: t('sponsors.reload'),
            onPressed: _reload,
            icon: const Icon(Icons.refresh_outlined),
          ),
        ],
      ),
      body: FutureBuilder<JsonMap>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return _SponsorError(onRetry: _reload);
          }
          final sponsors = _sponsorList(snapshot.data?['data']);
          final stats = _sponsorMap(snapshot.data?['stats']);
          final inquiries = _sponsorMap(snapshot.data?['inquiries']);
          final clubs = _sponsorList(inquiries['clubs']);
          final outgoing = _sponsorList(inquiries['outgoing']);
          final countries =
              sponsors
                  .map((s) => _sponsorText(s['country_code']))
                  .where((s) => s.isNotEmpty)
                  .toSet()
                  .toList()
                ..sort();
          final regions =
              sponsors
                  .where(
                    (s) =>
                        _country == 'all' ||
                        _sponsorText(s['country_code']) == _country,
                  )
                  .map((s) => _sponsorText(s['region']))
                  .where((s) => s.isNotEmpty)
                  .toSet()
                  .toList()
                ..sort();
          final nearClub = clubs
              .where((club) => _sponsorInt(club['id']) == _nearbyClubId)
              .firstOrNull;
          final visible = sponsors.where((sponsor) {
            final haystack = [
              sponsor['name'],
              sponsor['city'],
              sponsor['region'],
              sponsor['country_code'],
            ].map((value) => _sponsorText(value).toLowerCase()).join(' ');
            return (_scope == 'all' ||
                    _sponsorText(sponsor['scope']) == _scope) &&
                (_country == 'all' ||
                    _sponsorText(sponsor['country_code']) == _country) &&
                (_region == 'all' ||
                    _sponsorText(sponsor['region']) == _region) &&
                (nearClub == null ||
                    (_sponsorText(sponsor['city']).isNotEmpty &&
                        _sponsorText(sponsor['city']).toLowerCase() ==
                            _sponsorText(nearClub['city']).toLowerCase())) &&
                haystack.contains(_query.trim().toLowerCase());
          }).toList();
          if (!_isSponsorAccount &&
              !_openedInitialSponsor &&
              widget.initialSponsorId != null) {
            _openedInitialSponsor = true;
            final target = sponsors
                .where((s) => _sponsorInt(s['id']) == widget.initialSponsorId)
                .firstOrNull;
            if (target != null) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (mounted) _openSponsor(target, clubs, outgoing);
              });
            }
          }

          return PageFrame(
            title: t('sponsors.title'),
            subtitle: clubs.isEmpty
                ? t('sponsors.subtitle')
                : _tx(
                    'Finde passende Unternehmen und frage für deinen Verein Sponsoring an.',
                    'Find suitable companies and request sponsorship for your club.',
                  ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AirmiusAdSlot(
                  placement: 'sponsor_section',
                  revision: _adRevision,
                ),
                TextField(
                  decoration: InputDecoration(
                    labelText: _tx('Sponsor suchen', 'Search sponsors'),
                    prefixIcon: const Icon(Icons.search),
                  ),
                  onChanged: (value) => setState(() => _query = value),
                ),
                const SizedBox(height: 12),
                const SizedBox(height: 16),
                Wrap(
                  spacing: 6,
                  children:
                      [
                            ('all', 'sponsors.all', 'total'),
                            ('platform', 'sponsors.platform', 'platform'),
                            ('club', 'sponsors.clubs', 'club'),
                            (
                              'outfit_subscription',
                              'sponsors.scope.outfit_subscription',
                              'outfit_subscription',
                            ),
                          ]
                          .map(
                            (option) => ChoiceChip(
                              selected: _scope == option.$1,
                              label: Text(
                                '${t(option.$2)} (${_sponsorInt(stats[option.$3])})',
                              ),
                              visualDensity: VisualDensity.compact,
                              onSelected: (_) =>
                                  setState(() => _scope = option.$1),
                            ),
                          )
                          .toList(),
                ),
                if (countries.isNotEmpty ||
                    regions.isNotEmpty ||
                    clubs.any((club) => _sponsorText(club['city']).isNotEmpty))
                  Material(
                    type: MaterialType.transparency,
                    child: ExpansionTile(
                      tilePadding: EdgeInsets.zero,
                      title: Text(t('sponsors.locationFilters')),
                      leading: const Icon(Icons.tune),
                      subtitle:
                          _country != 'all' ||
                              _region != 'all' ||
                              nearClub != null
                          ? Text(
                              [
                                if (_country != 'all') _country,
                                if (_region != 'all') _region,
                                if (nearClub != null)
                                  _sponsorText(nearClub['city']),
                              ].join(' · '),
                            )
                          : null,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: DropdownButtonFormField<String>(
                                initialValue: _country,
                                decoration: InputDecoration(
                                  labelText: _tx('Land', 'Country'),
                                ),
                                items: ['all', ...countries]
                                    .map(
                                      (value) => DropdownMenuItem(
                                        value: value,
                                        child: Text(
                                          value == 'all'
                                              ? _tx('Alle', 'All')
                                              : value,
                                        ),
                                      ),
                                    )
                                    .toList(),
                                onChanged: (value) => setState(() {
                                  _country = value ?? 'all';
                                  _region = 'all';
                                }),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: DropdownButtonFormField<String>(
                                key: ValueKey(_country),
                                initialValue: regions.contains(_region)
                                    ? _region
                                    : 'all',
                                decoration: InputDecoration(
                                  labelText: _tx('Region', 'Region'),
                                ),
                                items: ['all', ...regions]
                                    .map(
                                      (value) => DropdownMenuItem(
                                        value: value,
                                        child: Text(
                                          value == 'all'
                                              ? _tx('Alle', 'All')
                                              : value,
                                        ),
                                      ),
                                    )
                                    .toList(),
                                onChanged: (value) =>
                                    setState(() => _region = value ?? 'all'),
                              ),
                            ),
                          ],
                        ),
                        if (clubs.any(
                          (club) => _sponsorText(club['city']).isNotEmpty,
                        )) ...[
                          const SizedBox(height: 10),
                          DropdownButtonFormField<int?>(
                            initialValue: _nearbyClubId,
                            decoration: InputDecoration(
                              labelText: _tx('In meinem Ort', 'In my city'),
                            ),
                            items: [
                              DropdownMenuItem<int?>(
                                value: null,
                                child: Text(
                                  _tx('Überall suchen', 'Search everywhere'),
                                ),
                              ),
                              ...clubs
                                  .where(
                                    (club) =>
                                        _sponsorText(club['city']).isNotEmpty,
                                  )
                                  .map(
                                    (club) => DropdownMenuItem<int?>(
                                      value: _sponsorInt(club['id']),
                                      child: Text(
                                        '${_sponsorText(club['name'])} · ${_sponsorText(club['city'])}',
                                      ),
                                    ),
                                  ),
                            ],
                            onChanged: (value) =>
                                setState(() => _nearbyClubId = value),
                          ),
                        ],
                      ],
                    ),
                  ),
                const SizedBox(height: 12),
                if (visible.isEmpty)
                  AirmiusPanel(
                    child: Text(
                      t('sponsors.empty'),
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        color: airmiusMutedColor(context),
                        height: 1.4,
                      ),
                    ),
                  )
                else
                  ...visible.map(
                    (sponsor) => Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _SponsorCard(
                        sponsor: sponsor,
                        onOpen: _isSponsorAccount
                            ? null
                            : () => _openSponsor(sponsor, clubs, outgoing),
                        disabledLabel: _isSponsorAccount
                            ? _tx('Nur für Vereine', 'For clubs only')
                            : null,
                      ),
                    ),
                  ),
                if (clubs.isEmpty) const SizedBox(height: 12),
                if (clubs.isEmpty)
                  AirmiusPanel(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          t('sponsorApplication.title'),
                          style: TextStyle(
                            color: airmiusTextColor(context),
                            fontSize: 18,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          t('sponsorApplication.intro'),
                          style: TextStyle(
                            color: airmiusMutedColor(context),
                            height: 1.4,
                          ),
                        ),
                        const SizedBox(height: 12),
                        AirmiusButton(
                          label: t('sponsorApplication.open'),
                          icon: Icons.handshake_outlined,
                          onPressed: () => Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => const SponsorApplicationScreen(),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                if (clubs.isEmpty) const SizedBox(height: 14),
                if (clubs.isEmpty)
                  ClipRRect(
                    borderRadius: BorderRadius.circular(8),
                    child: AspectRatio(
                      aspectRatio: 4 / 5,
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          Image.asset(
                            'assets/images/sponsors/community-impact-hero.png',
                            fit: BoxFit.cover,
                            alignment: const Alignment(0.35, 0),
                          ),
                          const DecoratedBox(
                            decoration: BoxDecoration(
                              gradient: LinearGradient(
                                begin: Alignment.topCenter,
                                end: Alignment.bottomCenter,
                                colors: [
                                  Colors.transparent,
                                  Color(0x66000000),
                                  Color(0xEE000000),
                                ],
                                stops: [0, .42, 1],
                              ),
                            ),
                          ),
                          Padding(
                            padding: const EdgeInsets.all(22),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              mainAxisAlignment: MainAxisAlignment.end,
                              children: [
                                Eyebrow(
                                  _tx(
                                    'Partnerschaften mit Wirkung',
                                    'Partnerships with impact',
                                  ),
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  _tx(
                                    'Sport fördern. Region stärken. Marke sichtbar machen.',
                                    'Support sport. Strengthen communities. Build brand visibility.',
                                  ),
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 27,
                                    height: 1.12,
                                    fontWeight: FontWeight.w900,
                                  ),
                                ),
                                const SizedBox(height: 10),
                                Text(
                                  _tx(
                                    'Entdecke Vereine und Projekte, die zu deinem Unternehmen passen.',
                                    'Discover clubs and projects that fit your business.',
                                  ),
                                  style: const TextStyle(
                                    color: Color(0xFFE5E7EB),
                                    height: 1.4,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                const SizedBox(height: 14),
                if (clubs.isEmpty) _SponsorBenefits(text: _tx),
                const SizedBox(height: 14),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _SponsorBenefits extends StatelessWidget {
  const _SponsorBenefits({required this.text});

  final String Function(String de, String en) text;

  @override
  Widget build(BuildContext context) {
    final items = [
      (
        Icons.location_on_outlined,
        text('Regionale Sichtbarkeit', 'Local visibility'),
        text(
          'Erreiche Mitglieder, Familien und Unterstützer direkt im Vereinsumfeld.',
          'Reach members, families and supporters in their club community.',
        ),
      ),
      (
        Icons.favorite_border,
        text('Nachvollziehbare Wirkung', 'Visible impact'),
        text(
          'Zeige transparent, welche Projekte und Ausrüstung du ermöglichst.',
          'Show which projects and equipment your support makes possible.',
        ),
      ),
      (
        Icons.handshake_outlined,
        text('Passende Partnerschaften', 'Relevant partnerships'),
        text(
          'Finde Engagements passend zu Marke, Region und Zielgruppe.',
          'Find opportunities aligned with your brand, region and audience.',
        ),
      ),
    ];

    return AirmiusPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            text('Warum Vereine fördern?', 'Why support clubs?'),
            style: TextStyle(
              color: airmiusTextColor(context),
              fontSize: 19,
              fontWeight: FontWeight.w900,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            text(
              'Engagement, das Menschen erreicht und sichtbar bleibt.',
              'Support that reaches people and remains visible.',
            ),
            style: TextStyle(color: airmiusMutedColor(context), height: 1.4),
          ),
          const SizedBox(height: 14),
          for (var index = 0; index < items.length; index++) ...[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(items[index].$1, color: airmiusAccentColor(context)),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        items[index].$2,
                        style: TextStyle(
                          color: airmiusTextColor(context),
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        items[index].$3,
                        style: TextStyle(
                          color: airmiusMutedColor(context),
                          height: 1.35,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (index != items.length - 1) ...[
              const SizedBox(height: 14),
              Divider(color: airmiusBorderColor(context), height: 1),
              const SizedBox(height: 14),
            ],
          ],
        ],
      ),
    );
  }
}

class _SponsorCard extends StatelessWidget {
  const _SponsorCard({
    required this.sponsor,
    required this.onOpen,
    this.disabledLabel,
  });

  final JsonMap sponsor;
  final VoidCallback? onOpen;
  final String? disabledLabel;

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    final logo = sponsorLogoUrl(context, sponsor);
    final club = _sponsorText(_sponsorMap(sponsor['club'])['name']);
    final scope = _sponsorText(sponsor['scope'], fallback: 'platform');
    return AirmiusPanel(
      onTap: onOpen,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 72,
            height: 72,
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(
              color: airmiusSurfaceColor(context),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: airmiusBorderColor(context)),
            ),
            child: logo == null
                ? Icon(
                    Icons.handshake_outlined,
                    color: airmiusAccentColor(context),
                    size: 32,
                  )
                : Image.network(
                    logo,
                    fit: BoxFit.contain,
                    errorBuilder: (_, _, _) => Icon(
                      Icons.handshake_outlined,
                      color: airmiusAccentColor(context),
                    ),
                  ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _sponsorText(
                    sponsor['name'],
                    fallback: t('sponsors.partner'),
                  ),
                  style: TextStyle(
                    color: airmiusTextColor(context),
                    fontSize: 17,
                    fontWeight: FontWeight.w900,
                  ),
                ),
                if (_sponsorText(sponsor['city']).isNotEmpty ||
                    _sponsorText(sponsor['region']).isNotEmpty)
                  Text(
                    [sponsor['city'], sponsor['region']]
                        .map(_sponsorText)
                        .where((value) => value.isNotEmpty)
                        .join(' · '),
                  ),
                const SizedBox(height: 7),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    StatusPill(t('sponsors.scope.$scope')),
                    if (club.isNotEmpty)
                      StatusPill(
                        club,
                        color: Theme.of(context).colorScheme.secondary,
                      ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          if (onOpen != null)
            const Icon(Icons.chevron_right)
          else
            Tooltip(
              message: disabledLabel ?? '',
              child: Icon(
                Icons.lock_outline,
                color: airmiusMutedColor(context),
              ),
            ),
        ],
      ),
    );
  }
}

class _SponsorError extends StatelessWidget {
  const _SponsorError({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              Icons.handshake_outlined,
              color: Theme.of(context).colorScheme.error,
              size: 44,
            ),
            const SizedBox(height: 12),
            Text(t('sponsors.loadError')),
            const SizedBox(height: 12),
            AirmiusButton(
              label: t('sponsors.retry'),
              icon: Icons.refresh_outlined,
              onPressed: onRetry,
            ),
          ],
        ),
      ),
    );
  }
}

JsonMap _sponsorMap(Object? value) =>
    value is Map<String, dynamic> ? value : <String, dynamic>{};

List<JsonMap> _sponsorList(Object? value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList()
    : <JsonMap>[];

String _sponsorText(Object? value, {String fallback = ''}) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? fallback : text;
}

int _sponsorInt(Object? value) =>
    value is int ? value : int.tryParse('${value ?? ''}') ?? 0;
