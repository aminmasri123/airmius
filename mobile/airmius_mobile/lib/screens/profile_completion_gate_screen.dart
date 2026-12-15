import 'dart:async';

import 'package:flutter/material.dart';
import '../widgets/country_field.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_date_input.dart';
import '../core/airmius_l10n.dart';
import 'guardian_email_validation.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';

class ProfileCompletionGateScreen extends StatefulWidget {
  const ProfileCompletionGateScreen({super.key, required this.authState});

  final AirmiusAuthState authState;

  @override
  State<ProfileCompletionGateScreen> createState() =>
      _ProfileCompletionGateScreenState();
}

class _ProfileCompletionGateScreenState
    extends State<ProfileCompletionGateScreen> {
  late final TextEditingController _firstNameController;
  late final TextEditingController _lastNameController;
  late final TextEditingController _birthDateController;
  late final TextEditingController _countryController;
  late final TextEditingController _guardianEmailController;
  String _gender = '';
  String _accountType = 'athlete';
  String? _localError;

  @override
  void initState() {
    super.initState();
    final user = widget.authState.user;
    _firstNameController = TextEditingController(
      text: user?.firstName ?? _splitName(user).$1 ?? '',
    );
    _lastNameController = TextEditingController(
      text: user?.lastName ?? _splitName(user).$2 ?? '',
    );
    _birthDateController = TextEditingController(
      text: formatAirmiusDate(user?.birthDate),
    );
    _countryController = TextEditingController(
      text: (user?.country ?? 'DE').toUpperCase(),
    );
    _guardianEmailController = TextEditingController(
      text: user?.guardianEmail ?? '',
    );
    _gender = _genderValues.contains(user?.gender) ? user!.gender! : '';
  }

  @override
  void dispose() {
    _firstNameController.dispose();
    _lastNameController.dispose();
    _birthDateController.dispose();
    _countryController.dispose();
    _guardianEmailController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final loading =
        widget.authState.phase == AirmiusAuthPhase.loading ||
        widget.authState.isCompletingProfile;
    final birthDate = parseAirmiusDate(_birthDateController.text);
    final minor = birthDate != null && _isMinor(birthDate);
    final error = _localError ?? widget.authState.error;

    return Scaffold(
      backgroundColor: Theme.of(context).scaffoldBackgroundColor,
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 560),
            child: ListView(
              padding: const EdgeInsets.all(20),
              shrinkWrap: true,
              children: [
                const SizedBox(height: 12),
                Icon(
                  Icons.shield_outlined,
                  color: Theme.of(context).colorScheme.primary,
                  size: 48,
                ),
                const SizedBox(height: 18),
                Text(
                  scope.t('profileGate.title'),
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    color: airmiusTextColor(context),
                    fontSize: 28,
                    fontWeight: FontWeight.w900,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  scope.t('profileGate.body'),
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    color: airmiusMutedColor(context),
                    height: 1.4,
                  ),
                ),
                const SizedBox(height: 22),
                AirmiusPanel(
                  child: Column(
                    children: [
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Text(
                          scope.t('accountType.question'),
                          style: TextStyle(
                            color: airmiusTextColor(context),
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                      ),
                      const SizedBox(height: 10),
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final type in const [
                              ('athlete', Icons.directions_run_outlined),
                              ('coach', Icons.sports_outlined),
                              ('club', Icons.apartment_outlined),
                              ('sponsor', Icons.handshake_outlined),
                            ])
                              ChoiceChip(
                                selected: _accountType == type.$1,
                                avatar: Icon(type.$2, size: 18),
                                label: Text(scope.t('accountType.${type.$1}')),
                                onSelected: loading
                                    ? null
                                    : (_) => setState(
                                        () => _accountType = type.$1,
                                      ),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      AirmiusTextField(
                        label: scope.t('profileGate.firstName'),
                        icon: Icons.person_outline,
                        controller: _firstNameController,
                      ),
                      const SizedBox(height: 12),
                      AirmiusTextField(
                        label: scope.t('profileGate.lastName'),
                        icon: Icons.badge_outlined,
                        controller: _lastNameController,
                      ),
                      const SizedBox(height: 12),
                      AirmiusTextField(
                        label: scope.t('profileGate.birthDate'),
                        hint: scope.t('profileGate.birthDateHint'),
                        icon: Icons.cake_outlined,
                        controller: _birthDateController,
                        keyboardType: TextInputType.datetime,
                        inputFormatters: const [AirmiusDateInputFormatter()],
                        suffixIcon: IconButton(
                          onPressed: loading ? null : _pickBirthDate,
                          icon: Icon(
                            Icons.calendar_month_outlined,
                            color: Theme.of(context).colorScheme.primary,
                          ),
                        ),
                        onChanged: (_) => setState(() {}),
                      ),
                      const SizedBox(height: 12),
                      DropdownButtonFormField<String>(
                        initialValue: _gender.isEmpty ? null : _gender,
                        dropdownColor: airmiusSurfaceSoftColor(context),
                        decoration: InputDecoration(
                          labelText: scope.t('profileGate.gender'),
                          prefixIcon: Icon(
                            Icons.wc_outlined,
                            color: airmiusMutedColor(context),
                          ),
                        ),
                        style: TextStyle(
                          color: airmiusTextColor(context),
                          fontWeight: FontWeight.w800,
                        ),
                        items: [
                          DropdownMenuItem(
                            value: 'female',
                            child: Text(scope.t('profileGate.gender.female')),
                          ),
                          DropdownMenuItem(
                            value: 'male',
                            child: Text(scope.t('profileGate.gender.male')),
                          ),
                          DropdownMenuItem(
                            value: 'diverse',
                            child: Text(scope.t('profileGate.gender.diverse')),
                          ),
                          DropdownMenuItem(
                            value: 'not_specified',
                            child: Text(
                              scope.t('profileGate.gender.notSpecified'),
                            ),
                          ),
                        ],
                        onChanged: loading
                            ? null
                            : (value) => setState(() => _gender = value ?? ''),
                      ),
                      const SizedBox(height: 12),
                      CountryField(
                        label: scope.t('profileGate.country'),
                        controller: _countryController,
                      ),
                      if (minor) ...[
                        const SizedBox(height: 12),
                        AirmiusTextField(
                          label: scope.t('profileGate.guardianEmail'),
                          icon: Icons.family_restroom_outlined,
                          controller: _guardianEmailController,
                          keyboardType: TextInputType.emailAddress,
                        ),
                      ],
                      if (error != null && error.isNotEmpty) ...[
                        const SizedBox(height: 14),
                        Text(
                          error,
                          style: TextStyle(
                            color: AirmiusColors.red,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                const SizedBox(height: 18),
                AirmiusButton(
                  label: loading
                      ? scope.t('profileGate.saving')
                      : scope.t('profileGate.save'),
                  icon: Icons.save_outlined,
                  onPressed: loading ? null : _save,
                ),
                const SizedBox(height: 10),
                AirmiusButton(
                  label: scope.t('profileGate.signOut'),
                  icon: Icons.logout_outlined,
                  secondary: true,
                  onPressed: loading ? null : widget.authState.signOut,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _pickBirthDate() async {
    final initial =
        parseAirmiusDate(_birthDateController.text) ??
        DateTime(DateTime.now().year - 18, 1, 1);
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(1900),
      lastDate: DateTime.now(),
    );
    if (picked == null) return;
    setState(() => _birthDateController.text = formatAirmiusDate(picked));
  }

  Future<void> _save() async {
    final birthDate = parseAirmiusDate(_birthDateController.text);
    final country = _countryController.text.trim().toUpperCase();
    final missingFields = <String>[
      if (_firstNameController.text.trim().isEmpty)
        AirmiusScope.of(context).t('profileGate.firstName'),
      if (_lastNameController.text.trim().isEmpty)
        AirmiusScope.of(context).t('profileGate.lastName'),
      if (birthDate == null)
        AirmiusScope.of(context).t('profileGate.birthDate'),
      if (_gender.isEmpty) AirmiusScope.of(context).t('profileGate.gender'),
      if (country.length != 2)
        AirmiusScope.of(context).t('profileGate.country'),
    ];
    if (missingFields.isNotEmpty) {
      final scope = AirmiusScope.of(context);
      setState(
        () => _localError =
            '${scope.t('profileGate.validationPrefix')}${missingFields.join(', ')}.',
      );
      return;
    }
    if (birthDate != null && _isMinor(birthDate)) {
      final error = guardianEmailError(
        AirmiusScope.of(context),
        widget.authState.user?.email,
        _guardianEmailController.text,
      );
      if (error != null) {
        setState(() => _localError = error);
        return;
      }
    }

    setState(() => _localError = null);
    await widget.authState.completeProfile(
      payload: {
        'first_name': _firstNameController.text.trim(),
        'account_type': _accountType,
        'last_name': _lastNameController.text.trim(),
        'birth_date': formatAirmiusApiDate(birthDate),
        'gender': _gender,
        'country': country,
        'guardian_email': _guardianEmailController.text.trim(),
      },
      preserveAuthenticatedPhase: true,
    );
  }
}

class GuardianConsentPendingScreen extends StatefulWidget {
  const GuardianConsentPendingScreen({super.key, required this.authState});

  final AirmiusAuthState authState;

  @override
  State<GuardianConsentPendingScreen> createState() =>
      _GuardianConsentPendingScreenState();
}

class _GuardianConsentPendingScreenState
    extends State<GuardianConsentPendingScreen>
    with WidgetsBindingObserver {
  AirmiusApiClient? _client;
  AirmiusGuardianConsentStatus? _status;
  Timer? _timer;
  int _seconds = 0;
  bool _loading = true;
  bool _sending = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && !_loading && !_sending) {
      unawaited(_refresh());
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_client != null) return;
    final services = AirmiusServicesScope.of(context);
    _client = services.clientForSession(services.authState.session);
    unawaited(_loadStatus());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final email =
        _status?.guardianEmail ?? widget.authState.user?.guardianEmail;
    final rejected = _status?.status == 'rejected';
    final revoked = _status?.status == 'revoked';
    final pending = _status?.status == 'pending';
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 520),
            child: ListView(
              padding: const EdgeInsets.all(20),
              shrinkWrap: true,
              children: [
                AirmiusPanel(
                  gradient: true,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 76,
                        height: 76,
                        decoration: BoxDecoration(
                          color: Theme.of(
                            context,
                          ).colorScheme.primary.withValues(alpha: 0.13),
                          shape: BoxShape.circle,
                        ),
                        child: Icon(
                          rejected || revoked
                              ? Icons.gpp_bad_outlined
                              : Icons.mark_email_unread_outlined,
                          color: Theme.of(context).colorScheme.primary,
                          size: 42,
                        ),
                      ),
                      const SizedBox(height: 18),
                      Text(
                        scope.t(
                          rejected
                              ? 'guardian.rejectedTitle'
                              : revoked
                              ? 'guardian.revokedTitle'
                              : 'guardian.pendingTitle',
                        ),
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.headlineSmall
                            ?.copyWith(fontWeight: FontWeight.w900),
                      ),
                      const SizedBox(height: 10),
                      Text(
                        rejected
                            ? scope.t('guardian.rejectedBody')
                            : revoked
                            ? scope.t('guardian.revokedBody')
                            : email == null || email.isEmpty
                            ? scope.t('guardian.pendingBody')
                            : scope
                                  .t('guardian.pendingBodyWithEmail')
                                  .replaceFirst('{email}', email),
                        textAlign: TextAlign.center,
                        style: Theme.of(
                          context,
                        ).textTheme.bodyLarge?.copyWith(height: 1.45),
                      ),
                      if (_status?.consentVersion case final version?
                          when version.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(
                          scope
                              .t('guardian.consentVersion')
                              .replaceFirst('{version}', version),
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                      ],
                      if (_loading) ...[
                        const SizedBox(height: 18),
                        const LinearProgressIndicator(minHeight: 3),
                      ],
                      if (_error != null) ...[
                        const SizedBox(height: 14),
                        Text(
                          _error!,
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                      const SizedBox(height: 22),
                      AirmiusButton(
                        label: scope.t('guardian.statusRefresh'),
                        icon: Icons.refresh_outlined,
                        onPressed: _loading ? null : _refresh,
                      ),
                      const SizedBox(height: 10),
                      if (pending)
                        AirmiusButton(
                          label: _seconds > 0
                              ? scope
                                    .t('guardian.resendOwnIn')
                                    .replaceFirst('{seconds}', '$_seconds')
                              : scope.t('guardian.resendOwn'),
                          icon: Icons.outgoing_mail,
                          secondary: true,
                          onPressed: _loading || _sending || _seconds > 0
                              ? null
                              : _resend,
                        ),
                      const SizedBox(height: 10),
                      AirmiusButton(
                        label: scope.t('guardian.signOut'),
                        icon: Icons.logout_outlined,
                        secondary: true,
                        onPressed: _sending ? null : widget.authState.signOut,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                AirmiusPanel(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(
                        Icons.shield_outlined,
                        color: Theme.of(context).colorScheme.primary,
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Text(
                          scope.t('guardian.safetyBody'),
                          style: Theme.of(
                            context,
                          ).textTheme.bodyMedium?.copyWith(height: 1.4),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _loadStatus() async {
    if (_client == null) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await _client!.guardianConsentStatus();
      final status = AirmiusGuardianConsentStatus.fromJson(response);
      if (!mounted) return;
      setState(() {
        _status = status;
        _seconds = status.resendAvailableIn;
      });
      _startCountdown();
      if (status.status == 'approved' || !status.required) {
        await widget.authState.refreshUser();
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error is AirmiusApiException
            ? error.userMessage
            : AirmiusScope.of(context).t('guardian.pendingLoadError');
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _refresh() async {
    if (_client == null || _sending) return;
    await _loadStatus();
    if (!mounted) return;
    await widget.authState.refreshUser();
  }

  Future<void> _resend() async {
    if (_status?.status != 'pending' || _sending) return;
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final response = await _client!.resendOwnGuardianConsent();
      final status = AirmiusGuardianConsentStatus.fromJson(response);
      if (!mounted) return;
      setState(() {
        _status = status;
        _seconds = status.resendAvailableIn;
      });
      _startCountdown();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('guardian.pendingResent')),
        ),
      );
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error is AirmiusApiException
            ? error.userMessage
            : AirmiusScope.of(context).t('guardian.actionError');
      });
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  void _startCountdown() {
    _timer?.cancel();
    if (_seconds <= 0) return;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) return;
      if (_seconds <= 1) {
        timer.cancel();
        setState(() => _seconds = 0);
      } else {
        setState(() => _seconds--);
      }
    });
  }
}

const _genderValues = ['female', 'male', 'diverse', 'not_specified'];

(String?, String?) _splitName(AirmiusUser? user) {
  final name = user?.name.trim() ?? '';
  if (name.isEmpty) return (null, null);
  final parts = name.split(RegExp(r'\s+'));
  return (parts.first, parts.length > 1 ? parts.sublist(1).join(' ') : null);
}

bool _isMinor(DateTime birthDate) {
  final today = DateTime.now();
  var age = today.year - birthDate.year;
  if (today.month < birthDate.month ||
      (today.month == birthDate.month && today.day < birthDate.day)) {
    age--;
  }
  return age < 16;
}
