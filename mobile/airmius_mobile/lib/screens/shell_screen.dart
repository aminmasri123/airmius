import 'package:flutter/material.dart';

import 'dart:async';

import 'operations_hub_screen.dart';

import '../core/airmius_l10n.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_module_access.dart';
import '../core/airmius_mvp_surface.dart';
import '../core/airmius_notification_sync.dart';
import '../core/airmius_persona.dart';
import '../core/airmius_preferences.dart';
import '../core/airmius_theme.dart';
import '../core/airmius_services_scope.dart';
import '../navigation/airmius_module_destination.dart';
import '../models/app_tab.dart';
import '../models/club_summary.dart';
import '../models/footer_navigation_destination.dart';
import '../models/module_definition.dart';
import '../models/sidebar_groups.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/admin_two_factor_notice.dart';
import 'club_cockpit_screen.dart';
import 'clubs_screen.dart';
import 'conversations_center_screen.dart';
import 'feed_center_screen.dart';
import 'global_search_screen.dart';
import 'guest_portal_screen.dart';
import 'guest_club_directory_screen.dart';
import 'module_screen.dart';
import 'notifications_center_screen.dart';
import 'profile_screen.dart';
import 'settings_center_screen.dart';
import 'support_helpdesk_screen.dart';
import 'training_plans_logs_screen.dart';
import 'nutrition_center_screen.dart';
import 'marketplace_screen.dart';
import 'my_club_tasks_screen.dart';
import 'meeting_minutes_decision_log_suite_screen.dart';
import 'admin_backoffice_screen.dart';
import 'outfit_operations_screen.dart';
import 'platform_admin_screen.dart';
import 'planning_workspace_screen.dart';
import 'family_calendar_screen.dart';
import '../core/planning_labels.dart';

class ShellScreen extends StatefulWidget {
  const ShellScreen({super.key, this.preferences});

  final AirmiusPreferences? preferences;

  @override
  State<ShellScreen> createState() => _ShellScreenState();
}

typedef _ShellLocation = ({
  AppTab tab,
  ModuleDefinition? module,
  NutritionSection nutrition,
});

class _ShellScreenState extends State<ShellScreen> with WidgetsBindingObserver {
  final _sidebarStorage = PageStorageBucket();
  late final AirmiusPreferences _preferences;
  _ShellLocation _location = (
    tab: AppTab.feed,
    module: null,
    nutrition: NutritionSection.overview,
  );
  final List<_ShellLocation> _history = [];
  AppTab get _tab => _location.tab;
  ModuleDefinition? get _openedModule => _location.module;
  NutritionSection get _nutritionSection => _location.nutrition;
  final Set<int> _requestedClubIds = {};
  int _messageCount = 0;
  int _notificationCount = 0;
  Timer? _badgeTimer;
  bool _refreshingBadges = false;
  AirmiusAuthState? _menuAuth;
  AirmiusUser? _menuAccount;
  int? _meetingAccessUserId;
  Set<int> _meetingClubIds = {};
  bool _refreshingMeetingAccess = false;
  String? _roleHomeModuleTitle;
  List<FooterNavigationDestination> _footerDestinations =
      FooterNavigationDestination.defaultDestinations;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _preferences = widget.preferences ?? AirmiusPreferences();
    WidgetsBinding.instance.addPostFrameCallback((_) => _refreshBadgeCounts());
    _badgeTimer = Timer.periodic(
      const Duration(seconds: 5),
      (_) => _refreshBadgeCounts(),
    );
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(_refreshBadgeCounts());
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final auth = AirmiusServicesScope.of(context).authState;
    if (!identical(_menuAuth, auth)) {
      _menuAuth?.removeListener(_syncMenu);
      _menuAuth = auth..addListener(_syncMenu);
    }
    final user = auth.user;
    final userId = user?.id;
    if (_meetingAccessUserId != userId) {
      _meetingAccessUserId = userId;
      _meetingClubIds = {};
      if (userId != null) unawaited(_refreshMeetingAccess());
    }
    _syncMenu();
  }

  void _syncMenu() {
    final user = _menuAuth?.user;
    if (identical(user, _menuAccount)) return;
    final changedAccount = _menuAccount?.id != user?.id;
    _menuAccount = user;
    final home = user == null
        ? null
        : AirmiusPersonaResolver.homeModuleTitle(user);
    if (changedAccount ||
        _roleHomeModuleTitle != home ||
        !_canReturnTo(_location)) {
      setState(() {
        _roleHomeModuleTitle = home;
        _footerDestinations = FooterNavigationDestination.defaultsFor(user);
        _resetHome();
        if (changedAccount) {
          _requestedClubIds.clear();
          _messageCount = 0;
          _notificationCount = 0;
        }
      });
    } else {
      _history.removeWhere((location) => !_canReturnTo(location));
    }
    if (user != null) unawaited(_loadFooterNavigation());
  }

  bool _canReturnTo(_ShellLocation location) {
    final module = location.module;
    if (module != null) {
      return AirmiusMvpSurface.isModuleVisible(module) &&
          AirmiusModuleAccess.canOpen(_menuAccount, module.title);
    }
    return switch (location.tab) {
      AppTab.training => FooterNavigationDestination.training.isAvailableTo(
        _menuAccount,
      ),
      AppTab.clubs => FooterNavigationDestination.teams.isAvailableTo(
        _menuAccount,
      ),
      AppTab.nutrition => FooterNavigationDestination.nutrition.isAvailableTo(
        _menuAccount,
      ),
      AppTab.feed || AppTab.profile => true,
    };
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _menuAuth?.removeListener(_syncMenu);
    _badgeTimer?.cancel();
    super.dispose();
  }

  Future<void> _refreshBadgeCounts() async {
    if (!mounted ||
        _refreshingBadges ||
        WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed) {
      return;
    }
    _refreshingBadges = true;
    try {
      final services = AirmiusServicesScope.of(context);
      final sync = AirmiusNotificationSync.of(services);
      final revision = sync.revision;
      final repositories = services.repositories;
      // Await each best-effort request as soon as it starts. Starting both
      // futures before attaching an error handler allows a fast conversation
      // failure to reach the root zone while notifications are still loading.
      final notifications = await repositories.notifications.notifications();
      if (!mounted || sync != AirmiusNotificationSync.of(services)) return;
      sync.publish(notifications, revision);
      if (sync.revision == revision) {
        unawaited(sync.reconcileDelivered(services));
      }
      final nextNotificationCount =
          notifications.unreadCount ??
          notifications.items.where((item) => item.unread).length;
      if (sync.revision == revision &&
          _notificationCount != nextNotificationCount) {
        setState(() => _notificationCount = nextNotificationCount);
      }
      final conversations = await repositories.conversations.conversations();
      if (!mounted || sync != AirmiusNotificationSync.of(services)) return;
      final nextMessageCount =
          conversations.unreadCount ??
          conversations.items.fold<int>(
            0,
            (sum, conversation) => sum + conversation.unreadCount,
          );
      if (_messageCount != nextMessageCount) {
        setState(() => _messageCount = nextMessageCount);
      }
    } catch (_) {
      // Badge refresh is best-effort; both centers retain their own error state.
    } finally {
      _refreshingBadges = false;
    }
  }

  Future<void> _refreshMeetingAccess() async {
    if (_refreshingMeetingAccess) return;
    final services = AirmiusServicesScope.of(context);
    final userId = services.authState.user?.id;
    if (userId == null) return;
    _refreshingMeetingAccess = true;
    try {
      final response = await services
          .clientForSession(services.authState.session)
          .governanceMeetingNavigation();
      final data = response['data'];
      final ids = data is Map && data['club_ids'] is List
          ? (data['club_ids'] as List)
                .map((id) => id is int ? id : int.tryParse('$id'))
                .whereType<int>()
                .toSet()
          : <int>{};
      if (mounted &&
          AirmiusServicesScope.of(context).authState.user?.id == userId) {
        setState(() => _meetingClubIds = ids);
      }
    } catch (_) {
      if (mounted &&
          AirmiusServicesScope.of(context).authState.user?.id == userId) {
        setState(() => _meetingClubIds = {});
      }
    } finally {
      _refreshingMeetingAccess = false;
      if (mounted &&
          AirmiusServicesScope.of(context).authState.user?.id != userId) {
        unawaited(_refreshMeetingAccess());
      }
    }
  }

  Future<void> _loadFooterNavigation() async {
    final user = _menuAuth?.user;
    if (user == null) return;
    final stored = user.appFooterNavigation.isEmpty
        ? await _preferences.readFooterNavigation(user.id)
        : null;
    if (!mounted || !identical(_menuAuth?.user, user)) return;
    final destinations = sanitizeFooterNavigation(
      destinations: user.appFooterNavigation.isNotEmpty
          ? user.appFooterNavigation
                .map(FooterNavigationDestination.fromStorageKey)
                .whereType<FooterNavigationDestination>()
          : stored ?? FooterNavigationDestination.defaultsFor(user),
      user: user,
    );
    setState(() => _footerDestinations = destinations);
  }

  void _visit(_ShellLocation next) {
    if (_location == next) return;
    setState(() {
      _history.add(_location);
      _location = next;
    });
  }

  void _openTab(
    AppTab tab, {
    NutritionSection section = NutritionSection.overview,
  }) {
    _visit((tab: tab, module: null, nutrition: section));
  }

  void _showModule(ModuleDefinition module) {
    _visit((
      tab: AppTab.feed,
      module: module,
      nutrition: NutritionSection.overview,
    ));
  }

  Future<void> _chooseNutritionTab() async {
    final t = AirmiusScope.of(context).t;
    final selected = await showModalBottomSheet<NutritionSection>(
      context: context,
      backgroundColor: airmiusSurfaceColor(context),
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                t('nutrition.title'),
                style: TextStyle(
                  color: airmiusTextColor(context),
                  fontSize: 20,
                  fontWeight: FontWeight.w900,
                ),
              ),
              const SizedBox(height: 12),
              _NutritionChoiceTile(
                icon: Icons.restaurant_menu_outlined,
                title: t('nutrition.title'),
                subtitle: t('nutrition.dailyOverview'),
                onTap: () => Navigator.pop(context, NutritionSection.overview),
              ),
              const SizedBox(height: 8),
              _NutritionChoiceTile(
                icon: Icons.water_drop_outlined,
                title: t('nutrition.addWater'),
                subtitle: t('nutrition.waterAmount'),
                onTap: () => Navigator.pop(context, NutritionSection.drink),
              ),
            ],
          ),
        ),
      ),
    );
    if (selected == null || !mounted) return;
    _openTab(AppTab.nutrition, section: selected);
  }

  void _handleBackNavigation() {
    if (_isAtRoleHome) return;
    setState(() {
      while (_history.isNotEmpty) {
        final previous = _history.removeLast();
        if (_canReturnTo(previous)) {
          _location = previous;
          return;
        }
      }
      _resetHome();
    });
  }

  ModuleDefinition? _moduleByTitle(String? title) {
    if (title == null) return null;
    for (final module in appModules) {
      if (module.title == title) return module;
    }
    return null;
  }

  void _resetHome() {
    _history.clear();
    _location = (
      tab: AppTab.feed,
      module: _moduleByTitle(_roleHomeModuleTitle),
      nutrition: NutritionSection.overview,
    );
  }

  void _openRoleHome() => setState(_resetHome);

  bool get _isAtRoleHome =>
      _history.isEmpty &&
      _openedModule?.title == _roleHomeModuleTitle &&
      _tab == AppTab.feed;

  void _openModule(ModuleDefinition module) {
    if (!AirmiusMvpSurface.isModuleVisible(module)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('module.hiddenInMvp')),
        ),
      );
      return;
    }

    final user = AirmiusServicesScope.of(context).authState.user;
    if (!AirmiusModuleAccess.canOpen(user, module.title)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('adminHub.forbiddenBody')),
        ),
      );
      return;
    }

    if (module.title == 'Feed') {
      _openTab(AppTab.feed);
      return;
    }
    if (module.title == 'Nachrichten') {
      Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => const ConversationsCenterScreen()),
      );
      return;
    }
    if (module.title == 'Vereine & Teams') {
      _openTab(AppTab.clubs);
      return;
    }
    if (module.title == 'Einstellungen') {
      unawaited(_openSettings());
      return;
    }
    // Marketplace uses the real shell so the shared app bar, drawer,
    // messages, notifications and profile actions remain available.
    if (module.title == 'Marketplace') {
      _showModule(module);
      return;
    }
    if (module.title == 'Eltern & Jugendschutz' &&
        !_canOpenGuardianCenter(
          AirmiusServicesScope.of(context).authState.user,
        )) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('guardian.forbiddenBody')),
        ),
      );
      return;
    }
    if (module.title == 'Trainer-Cockpit' &&
        !_canOpenTrainerCockpit(
          AirmiusServicesScope.of(context).authState.user,
        )) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(AirmiusScope.of(context).t('coach.forbidden'))),
      );
      return;
    }
    if (module.title == 'Vereins-Cockpit' &&
        !_canOpenClubCockpit(AirmiusServicesScope.of(context).authState.user)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('clubHub.forbidden')),
        ),
      );
      return;
    }
    if (module.title == 'Admin' &&
        !AirmiusModuleAccess.canOpenAdmin(
          AirmiusServicesScope.of(context).authState.user,
        )) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('adminHub.forbidden')),
        ),
      );
      return;
    }
    if (const {
          'Rollen & Rechte',
          'Gamification-Regeln',
          'Nutzer',
        }.contains(module.title) &&
        !AirmiusModuleAccess.canOpenPlatformSection(
          AirmiusServicesScope.of(context).authState.user,
          module.title == 'Rollen & Rechte' ? 'roles' : 'users',
        )) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('adminHub.forbiddenBody')),
        ),
      );
      return;
    }
    if (module.title == 'Admin') {
      final user = AirmiusServicesScope.of(context).authState.user!;
      final canManageCommerce =
          user.can('subscriptions.manage') || user.can('marketplace.manage');
      final canManageBackoffice =
          user.can('subscriptions.manage') ||
          user.can('billing.manage') ||
          user.can('finance.view') ||
          user.can('finance.edit') ||
          user.can('system.manage');
      final canManageOutfits = user.can('outfit-subscriptions.manage');
      if (canManageOutfits &&
          !canManageCommerce &&
          !canManageBackoffice &&
          !user.can('system.manage')) {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => const OutfitOperationsScreen()),
        );
        return;
      }
      if (canManageBackoffice &&
          !canManageCommerce &&
          !user.can('system.manage')) {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => const AdminBackofficeScreen()),
        );
        return;
      }
      if (user.can('system.manage') && !canManageCommerce) {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => const PlatformAdminScreen()),
        );
        return;
      }
    }

    final screen = _screenForModule(module.title);
    if (screen != null) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => screen));
      return;
    }

    _showModule(module);
  }

  Future<void> _openSettings() async {
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => SettingsCenterScreen(
          preferences: _preferences,
          onFooterNavigationChanged: () {
            unawaited(_loadFooterNavigation());
          },
        ),
      ),
    );
  }

  void _openFooterDestination(FooterNavigationDestination destination) {
    switch (destination) {
      case FooterNavigationDestination.training:
        _openTab(AppTab.training);
      case FooterNavigationDestination.teams:
        final user = AirmiusServicesScope.of(context).authState.user;
        if (AirmiusModuleAccess.canOpenClubCockpit(user)) {
          unawaited(
            Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => const ClubCockpitScreen(initialAction: 'teams'),
              ),
            ),
          );
          return;
        }
        _openTab(AppTab.clubs);
      case FooterNavigationDestination.feed:
        _openTab(AppTab.feed);
      case FooterNavigationDestination.nutrition:
        _openTab(AppTab.nutrition);
      case FooterNavigationDestination.profile:
        _openTab(AppTab.profile);
      case FooterNavigationDestination.drink:
        _openTab(AppTab.nutrition, section: NutritionSection.drink);
      case FooterNavigationDestination.settings:
        unawaited(_openSettings());
      case FooterNavigationDestination.messages:
        unawaited(_openMessages());
      case FooterNavigationDestination.clubTodos:
        unawaited(
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => const MyClubTasksScreen()),
          ),
        );
        return;
      case FooterNavigationDestination.clubCalendar:
        unawaited(
          Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) =>
                  const ClubCockpitScreen(initialAction: 'calendar'),
            ),
          ),
        );
        return;
      case _:
        final moduleTitle = destination.moduleTitle;
        if (moduleTitle == null) return;
        for (final module in appModules) {
          if (module.title == moduleTitle) {
            _openModule(module);
            return;
          }
        }
    }
  }

  Future<void> _openMessages() async {
    await Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => const ConversationsCenterScreen()),
    );
    if (mounted) unawaited(_refreshBadgeCounts());
  }

  FooterNavigationDestination? get _activeFooterDestination {
    final module = _openedModule;
    if (module != null) {
      return switch (module.title) {
        'Vereins-Cockpit' => FooterNavigationDestination.clubCockpit,
        'Trainer-Cockpit' => FooterNavigationDestination.coachCockpit,
        'Arbeitsbereiche' => FooterNavigationDestination.workspaces,
        'Sponsoren' => FooterNavigationDestination.sponsors,
        'Marketplace' => FooterNavigationDestination.marketplace,
        _ => null,
      };
    }
    return switch (_tab) {
      AppTab.training => FooterNavigationDestination.training,
      AppTab.clubs => FooterNavigationDestination.teams,
      AppTab.feed => FooterNavigationDestination.feed,
      AppTab.nutrition =>
        _nutritionSection == NutritionSection.drink &&
                _footerDestinations.contains(FooterNavigationDestination.drink)
            ? FooterNavigationDestination.drink
            : FooterNavigationDestination.nutrition,
      AppTab.profile => FooterNavigationDestination.profile,
    };
  }

  Widget? _screenForModule(String title) {
    return AirmiusModuleDestination.resolve(
      context,
      title,
      requestedClubIds: _requestedClubIds,
      onRequestClub: _requestClub,
      onWithdrawClub: _withdrawClub,
      preferences: _preferences,
      onFooterNavigationChanged: () => unawaited(_loadFooterNavigation()),
    );
  }

  void _requestClub(ClubSummary club) {
    setState(() => _requestedClubIds.add(club.id));
    _openTab(AppTab.clubs);
    _refreshBadgeCounts();
  }

  void _withdrawClub(ClubSummary club) {
    setState(() => _requestedClubIds.remove(club.id));
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final theme = Theme.of(context);
    final navBackground = _bottomNavBackground(context);
    final authState = AirmiusServicesScope.of(context).authState;
    final userLabel = _userInitials(
      firstName: authState.user?.firstName,
      lastName: authState.user?.lastName,
      name: authState.user?.name,
    );
    final page = _openedModule != null
        ? _openedModule!.title == 'Vereins-Cockpit'
              ? _screenForModule('Vereins-Cockpit') ?? const SizedBox.shrink()
              : _openedModule!.title == 'Marketplace'
              ? const MarketplaceScreen()
              : ModuleScreen(
                  module: _openedModule!,
                  requestedClubIds: _requestedClubIds,
                  onRequestClub: _requestClub,
                  onWithdrawClub: _withdrawClub,
                  autoOpen: _openedModule!.title == _roleHomeModuleTitle,
                )
        : switch (_tab) {
            AppTab.training => const TrainingPlansLogsScreen(),
            AppTab.clubs => ClubsScreen(
              showAppBar: false,
              requestedClubIds: _requestedClubIds,
              onRequestClub: _requestClub,
              onWithdrawClub: _withdrawClub,
            ),
            AppTab.feed => const FeedCenterScreen(),
            AppTab.nutrition => NutritionCenterScreen(
              initialSection: _nutritionSection,
              onSectionChanged: (section) =>
                  _openTab(AppTab.nutrition, section: section),
            ),
            AppTab.profile => const ProfileScreen(),
          };

    return PopScope(
      canPop: _isAtRoleHome,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) return;
        _handleBackNavigation();
      },
      child: Scaffold(
        backgroundColor: theme.scaffoldBackgroundColor,
        appBar: AirmiusTopBar(
          title: _openedModule == null
              ? scope.t(_tab.i18nKey)
              : scope.copy(_openedModule!.title),
          onLogoTap: _openRoleHome,
          onSearch: () => Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => GlobalSearchScreen()),
          ),
          onMessages: () async {
            await _openMessages();
          },
          onNotifications: () async {
            await Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => NotificationsCenterScreen()),
            );
            if (mounted) _refreshBadgeCounts();
          },
          messageCount: _messageCount,
          notificationCount: _notificationCount,
          userLabel: userLabel,
          userImageUrl: authState.user?.avatarUrl,
          onOpenProfile: authState.isAuthenticated
              ? () => _openTab(AppTab.profile)
              : null,
          onOpenSettings: authState.isAuthenticated
              ? () => unawaited(_openSettings())
              : null,
          onSignOut: authState.isAuthenticated ? authState.signOut : null,
        ),
        drawer: PageStorage(
          bucket: _sidebarStorage,
          child: _ModuleDrawer(
            currentModule: _openedModule?.title,
            canOpenMeetings: _meetingClubIds.isNotEmpty,
            currentTab: _tab,
            onOpenTab: _openTab,
            onChooseNutritionTab: _chooseNutritionTab,
            onOpenModule: _openModule,
            onSignOut: () {
              Navigator.pop(context);
              authState.signOut();
            },
          ),
        ),
        onDrawerChanged: (isOpen) {
          if (isOpen) {
            unawaited(_refreshMeetingAccess());
            unawaited(authState.validateSession());
          }
        },
        body: page,
        bottomNavigationBar: DecoratedBox(
          decoration: BoxDecoration(
            color: navBackground,
            border: Border(top: BorderSide(color: theme.dividerColor)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(
                  alpha: theme.brightness == Brightness.dark ? 0.22 : 0.08,
                ),
                blurRadius: 18,
                offset: const Offset(0, -8),
              ),
            ],
          ),
          child: IntrinsicHeight(
            child: _PersonalizedBottomNavigation(
              destinations: _footerDestinations,
              activeDestination: _activeFooterDestination,
              messageCount: _messageCount,
              onSelected: _openFooterDestination,
            ),
          ),
        ),
      ),
    );
  }
}

class _PersonalizedBottomNavigation extends StatelessWidget {
  const _PersonalizedBottomNavigation({
    required this.destinations,
    required this.activeDestination,
    required this.messageCount,
    required this.onSelected,
  });

  final List<FooterNavigationDestination> destinations;
  final FooterNavigationDestination? activeDestination;
  final int messageCount;
  final ValueChanged<FooterNavigationDestination> onSelected;

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final theme = Theme.of(context);
    final accent = theme.colorScheme.primary;
    final muted = airmiusMutedColor(context);
    final text = airmiusTextColor(context);
    final user = AirmiusServicesScope.of(context).authState.user;

    return SafeArea(
      top: false,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 72),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final destination in destinations)
              Expanded(
                // Reserve extra room for longer labels with large system text.
                // Keep short destinations at least as wide as six characters.
                flex:
                    MediaQuery.textScalerOf(context).scale(10) >= 13 &&
                        MediaQuery.sizeOf(context).width >= 360
                    ? scope
                          .t(destination.labelKeyFor(user))
                          .characters
                          .length
                          .clamp(6, 9)
                    : 1,
                child: Semantics(
                  button: true,
                  selected: activeDestination == destination,
                  label: scope.t(destination.labelKeyFor(user)),
                  child: InkWell(
                    onTap: () => onSelected(destination),
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(2, 6, 2, 5),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Container(
                            constraints: const BoxConstraints(
                              minWidth: 48,
                              minHeight: 32,
                            ),
                            padding: const EdgeInsets.symmetric(horizontal: 10),
                            decoration: BoxDecoration(
                              color: activeDestination == destination
                                  ? accent.withValues(
                                      alpha: theme.brightness == Brightness.dark
                                          ? 0.22
                                          : 0.14,
                                    )
                                  : Colors.transparent,
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Center(
                              child: _FooterNavigationIcon(
                                destination: destination,
                                active: activeDestination == destination,
                                messageCount: messageCount,
                                activeColor: accent,
                                inactiveColor: muted,
                              ),
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            scope.t(destination.labelKeyFor(user)),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              color: activeDestination == destination
                                  ? text
                                  : muted,
                              fontSize: destinations.length <= 3 ? 12 : 9.5,
                              height: 1,
                              fontWeight: activeDestination == destination
                                  ? FontWeight.w900
                                  : FontWeight.w700,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _FooterNavigationIcon extends StatelessWidget {
  const _FooterNavigationIcon({
    required this.destination,
    required this.active,
    required this.messageCount,
    required this.activeColor,
    required this.inactiveColor,
  });

  final FooterNavigationDestination destination;
  final bool active;
  final int messageCount;
  final Color activeColor;
  final Color inactiveColor;

  @override
  Widget build(BuildContext context) {
    final icon = Icon(
      active ? destination.selectedIcon : destination.icon,
      size: 24,
      color: active ? activeColor : inactiveColor,
    );
    if (destination != FooterNavigationDestination.messages ||
        messageCount <= 0) {
      return icon;
    }
    final count = messageCount > 99 ? '99+' : '$messageCount';
    return Stack(
      clipBehavior: Clip.none,
      children: [
        icon,
        PositionedDirectional(
          top: -8,
          end: -12,
          child: Container(
            constraints: const BoxConstraints(minWidth: 18, minHeight: 18),
            padding: const EdgeInsets.symmetric(horizontal: 4),
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.error,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(
                color: _bottomNavBackground(context),
                width: 1.5,
              ),
            ),
            child: Center(
              child: Text(
                count,
                style: TextStyle(
                  color: Theme.of(context).colorScheme.onError,
                  fontSize: 9,
                  fontWeight: FontWeight.w900,
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

Color _bottomNavBackground(BuildContext context) {
  final theme = Theme.of(context);
  final mix = theme.brightness == Brightness.dark ? 0.78 : 0.96;
  return Color.lerp(
        theme.scaffoldBackgroundColor,
        theme.colorScheme.surface,
        mix,
      ) ??
      theme.colorScheme.surface;
}

Color _drawerBackground(BuildContext context) {
  final theme = Theme.of(context);
  if (theme.brightness == Brightness.dark) {
    return theme.appBarTheme.backgroundColor ?? theme.colorScheme.surface;
  }
  return Color.lerp(
        theme.scaffoldBackgroundColor,
        theme.colorScheme.surface,
        0.92,
      ) ??
      theme.colorScheme.surface;
}

Color _shellText(BuildContext context) {
  return Theme.of(context).textTheme.bodyLarge?.color ?? AirmiusColors.text;
}

Color _shellMuted(BuildContext context) {
  return Theme.of(context).textTheme.bodyMedium?.color ?? AirmiusColors.muted;
}

String? _userInitials({String? firstName, String? lastName, String? name}) {
  final fullName = [firstName, lastName]
      .whereType<String>()
      .map((part) => part.trim())
      .where((part) => part.isNotEmpty)
      .join(' ');
  final source = fullName.trim().isNotEmpty ? fullName : name;
  final initials = initialsFromName(source, fallback: '');
  return initials.isEmpty ? null : initials;
}

class _ModuleDrawer extends StatelessWidget {
  const _ModuleDrawer({
    this.currentModule,
    required this.canOpenMeetings,
    required this.currentTab,
    required this.onOpenTab,
    required this.onChooseNutritionTab,
    required this.onOpenModule,
    required this.onSignOut,
  });

  final bool canOpenMeetings;
  final String? currentModule;
  final AppTab currentTab;
  final ValueChanged<AppTab> onOpenTab;
  final Future<void> Function() onChooseNutritionTab;
  final ValueChanged<ModuleDefinition> onOpenModule;
  final VoidCallback onSignOut;

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final user = AirmiusServicesScope.of(context).authState.user;
    final clubNavigation =
        user != null && AirmiusModuleAccess.canOpenClubTasks(user);
    final trainerNavigation =
        user != null &&
        !clubNavigation &&
        AirmiusModuleAccess.canOpenTrainerCockpit(user);
    final sponsorNavigation =
        user != null && AirmiusPersonaResolver.isSponsorAccount(user);
    final recommendedModules = user == null
        ? const <String>{}
        : AirmiusPersonaResolver.navigationModules(user);
    final availableModules = appModules
        .where(AirmiusMvpSurface.isModuleVisible)
        .where((module) => AirmiusModuleAccess.canOpen(user, module.title))
        .where((module) => recommendedModules.contains(module.title))
        .toList();
    final modules = {
      for (final module in availableModules) module.title: module,
    };
    final groups = <String, List<Widget>>{
      for (final key in sidebarGroups.keys) key: [],
    };
    final activeGroups = <String>{};
    void add(
      String group,
      IconData icon,
      String label,
      VoidCallback action, {
      bool active = false,
    }) {
      if (active) activeGroups.add(group);
      groups[group]!.add(
        _DrawerTab(icon: icon, label: label, active: active, onTap: action),
      );
    }

    bool activeTab(AppTab tab) => currentModule == null && currentTab == tab;
    if (trainerNavigation) {
      add(
        'sport',
        Icons.fitness_center_outlined,
        scope.t('training.nav'),
        () => _selectTab(context, AppTab.training),
        active: activeTab(AppTab.training),
      );
    }
    for (final group in sidebarGroups.entries) {
      for (final title in group.value) {
        final module = modules[title];
        if (module == null) continue;
        // The primary training tab already opens this destination for trainers.
        if (trainerNavigation && title == 'Trainingsplanung') continue;
        final tab = switch (title) {
          'Feed' => AppTab.feed,
          'Vereine & Teams' => AppTab.clubs,
          'Ernährung' => AppTab.nutrition,
          _ => null,
        };
        final label = title == 'Sponsoren' && sponsorNavigation
            ? scope.t('sponsorCockpit.title')
            : trainerNavigation
            ? _trainerDrawerLabel(scope, title)
            : scope.copy(title);
        add(group.key, module.icon, label, () {
          if (title == 'Ernährung') {
            Navigator.pop(context);
            onChooseNutritionTab();
          } else if (tab != null) {
            _selectTab(context, tab);
          } else {
            Navigator.pop(context);
            onOpenModule(module);
          }
        }, active: currentModule == title || (tab != null && activeTab(tab)));
      }
    }
    if (clubNavigation) {
      add(
        'club',
        Icons.checklist_outlined,
        scope.t('footerNav.clubTodos'),
        () => _openScreen(
          context,
          const ClubCockpitScreen(initialAction: 'todos'),
        ),
      );
      add(
        'club',
        Icons.calendar_month_outlined,
        scope.t('footerNav.clubCalendar'),
        () => _openScreen(
          context,
          const ClubCockpitScreen(initialAction: 'calendar'),
        ),
      );
    }
    if (canOpenMeetings) {
      add(
        'management',
        Icons.fact_check_outlined,
        scope.copy('Sitzungen & Beschlüsse'),
        () =>
            _openScreen(context, const MeetingMinutesDecisionLogSuiteScreen()),
      );
    }
    add(
      'sport',
      Icons.emoji_events_outlined,
      planningLabel(scope.language, 'competitions'),
      () => _openScreen(context, const CompetitionPlanningScreen()),
    );
    add(
      'sport',
      Icons.timeline_outlined,
      planningLabel(scope.language, 'seasons'),
      () => _openScreen(context, const SeasonPlanningScreen()),
    );
    add(
      'club',
      Icons.family_restroom_outlined,
      planningLabel(scope.language, 'family'),
      () => _openScreen(context, const FamilyCalendarScreen()),
    );
    add(
      'discover',
      Icons.travel_explore_outlined,
      scope.t('guestPortal.clubs'),
      () => _openScreen(context, const GuestClubDirectoryScreen()),
    );
    add(
      'account',
      Icons.support_agent_outlined,
      scope.copy('Support'),
      () => _openScreen(context, const SupportHelpdeskScreen()),
    );
    add(
      'discover',
      Icons.public_outlined,
      scope.t('shell.guestPage'),
      () => _openScreen(context, const GuestPortalScreen()),
    );
    if (AirmiusMvpSurface.isOperationsHubVisible) {
      add(
        'management',
        Icons.hub_outlined,
        scope.t('ops.hub'),
        () => _openScreen(context, OperationsHubScreen()),
      );
    }
    final theme = Theme.of(context);
    final icons = [
      Icons.fitness_center_outlined,
      Icons.forum_outlined,
      Icons.groups_outlined,
      Icons.admin_panel_settings_outlined,
      Icons.explore_outlined,
      Icons.settings_outlined,
    ];
    return SizedBox(
      width: MediaQuery.of(context).size.width > 440
          ? 400
          : MediaQuery.of(context).size.width,
      child: Material(
        color: _drawerBackground(context),
        child: SafeArea(
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 16, 12, 12),
                child: Row(
                  children: [
                    const Expanded(child: AirmiusLogo()),
                    IconButton(
                      tooltip: scope.t('shell.closeMenu'),
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close_rounded),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Card(
                  margin: EdgeInsets.zero,
                  child: ListTile(
                    leading: const Icon(Icons.account_circle_outlined),
                    title: Text(
                      user?.name ?? scope.t('profile'),
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    subtitle: Text(
                      modules.containsKey('Arbeitsbereiche')
                          ? scope.copy('Arbeitsbereiche')
                          : scope.copy('Profil'),
                    ),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () {
                      final workspace = modules['Arbeitsbereiche'];
                      if (workspace != null) {
                        Navigator.pop(context);
                        onOpenModule(workspace);
                      } else {
                        _selectTab(context, AppTab.profile);
                      }
                    },
                  ),
                ),
              ),
              const SizedBox(height: 12),
              Divider(height: 1, color: theme.dividerColor),
              Expanded(
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
                  children: [
                    AdminTwoFactorNotice(user: user, closeDrawer: true),
                    for (final group in groups.entries)
                      if (group.value.isNotEmpty)
                        ExpansionTile(
                          key: PageStorageKey(
                            'sidebar-${user?.id}-${group.key}',
                          ),
                          initiallyExpanded:
                              activeGroups.contains(group.key) ||
                              group.key == 'sport',
                          maintainState: true,
                          shape: const Border(),
                          collapsedShape: const Border(),
                          tilePadding: const EdgeInsets.symmetric(
                            horizontal: 12,
                            vertical: 4,
                          ),
                          childrenPadding: const EdgeInsetsDirectional.only(
                            start: 12,
                            bottom: 12,
                          ),
                          leading: Icon(
                            icons[groups.keys.toList().indexOf(group.key)],
                          ),
                          title: Text(
                            sidebarGroupLabel(group.key, scope.language.code),
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              color: activeGroups.contains(group.key)
                                  ? theme.colorScheme.primary
                                  : null,
                            ),
                          ),
                          children: group.value,
                        ),
                  ],
                ),
              ),
              Divider(height: 1, color: theme.dividerColor),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
                child: _DrawerTab(
                  icon: Icons.logout_outlined,
                  label: scope.t('shell.signOut'),
                  active: false,
                  onTap: onSignOut,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _selectTab(BuildContext context, AppTab tab) {
    Navigator.pop(context);
    onOpenTab(tab);
  }

  void _openScreen(BuildContext context, Widget screen) {
    Navigator.pop(context);
    Navigator.push(context, MaterialPageRoute(builder: (_) => screen));
  }
}

String _trainerDrawerLabel(AirmiusScope scope, String title) => switch (title) {
  'Events & Training' => scope.copy('Events & Anwesenheit'),
  'Dateien' => scope.copy('Teamdateien'),
  _ => scope.copy(title),
};

bool _canOpenGuardianCenter(AirmiusUser? user) {
  return AirmiusModuleAccess.canOpenGuardianCenter(user);
}

bool _canOpenTrainerCockpit(AirmiusUser? user) {
  return AirmiusModuleAccess.canOpenTrainerCockpit(user);
}

bool _canOpenClubCockpit(AirmiusUser? user) {
  return AirmiusModuleAccess.canOpenClubCockpit(user);
}

class _NutritionChoiceTile extends StatelessWidget {
  const _NutritionChoiceTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: airmiusSurfaceColor(context),
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: airmiusBorderColor(context)),
        ),
        child: Row(
          children: [
            Icon(icon, color: airmiusAccentColor(context)),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: TextStyle(
                      color: airmiusTextColor(context),
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    subtitle,
                    style: TextStyle(
                      color: airmiusMutedColor(context),
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
            Icon(Icons.chevron_right, color: airmiusMutedColor(context)),
          ],
        ),
      ),
    );
  }
}

class _DrawerTab extends StatelessWidget {
  const _DrawerTab({
    required this.icon,
    required this.label,
    required this.active,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final activeColor = theme.colorScheme.primary;
    final textColor = _shellText(context);
    final mutedColor = _shellMuted(context);
    final activeBackground = activeColor.withValues(
      alpha: theme.brightness == Brightness.dark ? 0.16 : 0.11,
    );

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
          decoration: BoxDecoration(
            color: active ? activeBackground : Colors.transparent,
            borderRadius: BorderRadius.circular(12),
          ),
          child: Row(
            children: [
              Icon(icon, size: 20, color: active ? activeColor : mutedColor),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  label,
                  style: TextStyle(
                    color: active ? textColor : mutedColor,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
