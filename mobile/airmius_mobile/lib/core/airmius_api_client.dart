import 'dart:convert';
import 'dart:math';

import 'airmius_preferences_store.dart';
import 'security_code.dart';
import 'airmius_club_member_invite_form_stub.dart'
    if (dart.library.html) 'airmius_club_member_invite_form_web.dart';
import 'airmius_team_create_form_stub.dart'
    if (dart.library.html) 'airmius_team_create_form_web.dart';

final _installationId = _loadInstallationId();

Future<String> _loadInstallationId() async {
  final store = createAirmiusPreferencesStore();
  const key = 'security_installation_id';
  final saved = await store.readString(key);
  if (saved != null && RegExp(r'^[a-f0-9]{64}$').hasMatch(saved)) return saved;
  final random = Random.secure();
  final id = List.generate(
    32,
    (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0'),
  ).join();
  await store.writeString(key, id);
  return id;
}

typedef AirmiusHeaders = Map<String, String>;
typedef AirmiusJson = Map<String, dynamic>;

class AirmiusApiRequest {
  const AirmiusApiRequest({
    required this.method,
    required this.path,
    this.body,
    this.query = const {},
    this.headers = const {},
  });

  final String method;
  final String path;
  final AirmiusJson? body;
  final Map<String, String> query;
  final AirmiusHeaders headers;
}

class AirmiusApiResponse {
  const AirmiusApiResponse({
    required this.statusCode,
    required this.body,
    this.headers = const {},
  });

  final int statusCode;
  final String body;
  final AirmiusHeaders headers;

  bool get ok => statusCode >= 200 && statusCode < 300;

  AirmiusJson get json {
    if (body.trim().isEmpty) return const {};
    final decoded = jsonDecode(body);
    if (decoded is Map<String, dynamic>) return decoded;
    return {'data': decoded};
  }
}

abstract class AirmiusApiTransport {
  Future<AirmiusApiResponse> send(AirmiusApiRequest request);
}

class AirmiusApiClient {
  const AirmiusApiClient({
    required this.transport,
    required this.baseUrl,
    this.token,
    this.locale = 'de',
  });

  final AirmiusApiTransport transport;
  final String baseUrl;
  final String? token;
  final String locale;

  Future<AirmiusJson> countryCatalog() =>
      _json('GET', '/api/v1/country-catalog');

  Future<AirmiusJson> governanceMeetingNavigation() =>
      _json('GET', '/api/v1/governance/meeting-navigation');

  Future<AirmiusJson> planningWorkspace() =>
      _json('GET', '/api/v1/planning/workspace');
  Future<AirmiusJson> planningCompetitions(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/competitions');
  Future<AirmiusJson> planningCompetition(int id) =>
      _json('GET', '/api/v1/competitions/$id');
  Future<AirmiusJson> savePlanningCompetition(
    int clubId,
    AirmiusJson body, {
    int? id,
  }) => _json(
    id == null ? 'POST' : 'PUT',
    id == null
        ? '/api/v1/clubs/$clubId/competitions'
        : '/api/v1/competitions/$id',
    body: body,
  );
  Future<AirmiusJson> deletePlanningCompetition(int id) =>
      _json('DELETE', '/api/v1/competitions/$id');
  Future<AirmiusJson> addPlanningComponent(
    int id,
    String kind,
    AirmiusJson body,
  ) => _json('POST', '/api/v1/competitions/$id/components/$kind', body: body);
  Future<AirmiusJson> removePlanningComponent(
    int id,
    String kind,
    int entryId,
  ) => _json('DELETE', '/api/v1/competitions/$id/components/$kind/$entryId');
  Future<AirmiusJson> nominatePlanningRoster(int id, AirmiusJson body) =>
      _json('POST', '/api/v1/competitions/$id/registrations', body: body);
  Future<AirmiusJson> planningRegistrationAction(
    int id,
    int registrationId,
    String action,
  ) => _json(
    'POST',
    '/api/v1/competitions/$id/registrations/$registrationId/$action',
  );
  Future<AirmiusJson> generatePlanningTournament(int id, AirmiusJson body) =>
      _json('POST', '/api/v1/competitions/$id/tournament', body: body);
  Future<AirmiusJson> savePlanningMatch(
    int id,
    int matchId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/competitions/$id/matches/$matchId', body: body);
  Future<AirmiusJson> savePlanningLineup(int id, AirmiusJson body) =>
      _json('POST', '/api/v1/competitions/$id/lineups', body: body);
  Future<AirmiusJson> addPlanningGame(int id, AirmiusJson body) =>
      _json('POST', '/api/v1/competitions/$id/games', body: body);
  Future<AirmiusJson> updatePlanningGame(
    int id,
    int gameId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/competitions/$id/games/$gameId', body: body);
  Future<AirmiusJson> savePlanningGameLineup(
    int id,
    int gameId,
    AirmiusJson body,
  ) =>
      _json('PUT', '/api/v1/competitions/$id/games/$gameId/lineup', body: body);
  Future<AirmiusJson> seasonPlans(int teamId) =>
      _json('GET', '/api/v1/teams/$teamId/season-plans');
  Future<AirmiusJson> saveSeasonPlan(int teamId, AirmiusJson body, {int? id}) =>
      _json(
        id == null ? 'POST' : 'PUT',
        '/api/v1/teams/$teamId/season-plans${id == null ? '' : '/$id'}',
        body: body,
      );
  Future<AirmiusJson> deleteSeasonPlan(int teamId, int id) =>
      _json('DELETE', '/api/v1/teams/$teamId/season-plans/$id');
  Future<AirmiusJson> familyCalendar(String month) =>
      _json('GET', '/api/v1/family-calendar', query: {'month': month});
  Future<AirmiusJson> saveFamilyCalendarEntry(AirmiusJson body, {int? id}) =>
      _json(
        id == null ? 'POST' : 'PUT',
        '/api/v1/family-calendar/entries${id == null ? '' : '/$id'}',
        body: body,
      );
  Future<AirmiusJson> deleteFamilyCalendarEntry(int id) =>
      _json('DELETE', '/api/v1/family-calendar/entries/$id');
  Future<AirmiusJson> respondFamilyCalendar(
    int eventId,
    int personId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/family-calendar/events/$eventId/people/$personId/response',
    body: body,
  );

  Future<AirmiusJson> saveCountry(AirmiusJson payload) =>
      _json('POST', '/api/v1/country-catalog', body: payload);

  Future<AirmiusJson> exchangeSocialLogin({
    required String code,
    required String verifier,
  }) async {
    return _json(
      'POST',
      '/api/v1/auth/social/exchange',
      body: {
        'code': code,
        'verifier': verifier,
        'installation_id': await _installationId,
      },
    );
  }

  Future<AirmiusJson> login({
    required String email,
    required String password,
    String deviceName = 'Airmius Mobile App',
  }) async {
    return _json(
      'POST',
      '/api/v1/auth/login',
      body: {
        'email': email,
        'password': password,
        'device_name': deviceName,
        'installation_id': await _installationId,
      },
    );
  }

  Future<AirmiusJson> completeTwoFactorChallenge({
    required String challengeToken,
    String? code,
    String? recoveryCode,
    String? emailCode,
  }) async {
    return _json(
      'POST',
      '/api/v1/auth/two-factor-challenge',
      body: {
        'challenge_token': challengeToken,
        'installation_id': await _installationId,
        if (code != null) 'code': normalizeSecurityCode(code),
        'recovery_code': ?recoveryCode,
        if (emailCode != null) 'email_code': normalizeSecurityCode(emailCode),
      },
    );
  }

  Future<AirmiusJson> requestTwoFactorEmailCode({
    required String challengeToken,
  }) {
    return _json(
      'POST',
      '/api/v1/auth/two-factor-challenge/email-code',
      body: {'challenge_token': challengeToken},
    );
  }

  Future<AirmiusJson> register(AirmiusJson payload) {
    return _json('POST', '/api/v1/auth/register', body: payload);
  }

  Future<AirmiusJson> registrationEmailStatus({required String email}) {
    return _json('GET', '/api/v1/auth/register/email', query: {'email': email});
  }

  Future<AirmiusJson> requestPasswordReset({required String email}) {
    return _json(
      'POST',
      '/api/v1/auth/forgot-password',
      body: {'email': email},
    );
  }

  Future<AirmiusJson> resetPassword({
    required String token,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) {
    return _json(
      'POST',
      '/api/v1/auth/reset-password',
      body: {
        'token': token,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
  }

  Future<AirmiusJson> me() => _json('GET', '/api/v1/me');

  Future<AirmiusJson> resendEmailVerification() =>
      _json('POST', '/api/v1/me/email/verification-notification');

  Future<AirmiusJson> verifyEmailLink({
    required int userId,
    required String hash,
    required Map<String, String> query,
  }) => _json(
    'GET',
    '/api/v1/auth/verify-email/$userId/${Uri.encodeComponent(hash)}',
    query: query,
  );

  Future<AirmiusJson> twoFactorStatus() =>
      _json('GET', '/api/v1/me/two-factor-authentication');

  Future<AirmiusJson> requestTwoFactorChangeCode(String purpose) => _json(
    'POST',
    '/api/v1/me/two-factor-authentication/email-code',
    body: {'purpose': purpose},
  );

  Future<AirmiusJson> enableTwoFactor({
    String? currentPassword,
    AirmiusJson? confirmation,
  }) => _json(
    'POST',
    '/api/v1/me/two-factor-authentication',
    body: confirmation ?? {'current_password': currentPassword},
  );

  Future<AirmiusJson> confirmTwoFactor({required String code}) => _json(
    'POST',
    '/api/v1/me/two-factor-authentication/confirm',
    body: {'code': normalizeSecurityCode(code)},
  );

  Future<AirmiusJson> disableTwoFactor({
    String? currentPassword,
    AirmiusJson? confirmation,
  }) => _json(
    'DELETE',
    '/api/v1/me/two-factor-authentication',
    body: confirmation ?? {'current_password': currentPassword},
  );

  Future<AirmiusJson> regenerateTwoFactorRecoveryCodes({
    String? currentPassword,
    AirmiusJson? confirmation,
  }) => _json(
    'POST',
    '/api/v1/me/two-factor-recovery-codes',
    body: confirmation ?? {'current_password': currentPassword},
  );

  Future<AirmiusJson> friendsMe() => me();

  Future<AirmiusJson> updateProfile(AirmiusJson payload) {
    return _json('PUT', '/api/v1/me/profile', body: payload);
  }

  Future<AirmiusJson> updatePassword({
    required String currentPassword,
    required String password,
    required String passwordConfirmation,
  }) {
    return _json(
      'PUT',
      '/api/v1/me/password',
      body: {
        'current_password': currentPassword,
        'password': password,
        'password_confirmation': passwordConfirmation,
      },
    );
  }

  Future<AirmiusJson> accountSessions() => _json('GET', '/api/v1/me/sessions');

  Future<AirmiusJson> clubKeys() => _json('GET', '/api/v1/me/club-keys');

  Future<AirmiusJson> createClubKey({
    required int clubId,
    required String name,
    required String access,
    required String currentPassword,
  }) => _json(
    'POST',
    '/api/v1/me/club-keys',
    body: {
      'club_id': clubId,
      'name': name.trim(),
      'access': access,
      'current_password': currentPassword,
    },
  );

  Future<AirmiusJson> revokeClubKey(int id) =>
      _json('DELETE', '/api/v1/me/club-keys/$id');

  Future<AirmiusJson> endAccountSession(int tokenId) =>
      _json('DELETE', '/api/v1/me/sessions/$tokenId');

  Future<AirmiusJson> endOtherAccountSessions() =>
      _json('DELETE', '/api/v1/me/sessions/others');

  Future<AirmiusJson> deleteProfilePhoto() =>
      _json('DELETE', '/api/v1/me/profile-photo');

  Future<AirmiusJson> logout() => _json('POST', '/api/v1/auth/logout');

  Future<AirmiusJson> apiMeta() => _json('GET', '/api/v1/meta');

  Future<AirmiusJson> requestAccountDeletionCode({required String password}) {
    return _json(
      'POST',
      '/api/v1/account/deletion-code',
      body: {'password': password},
    );
  }

  Future<AirmiusJson> deleteAccount({required String code}) {
    return _json('DELETE', '/api/v1/account', body: {'code': code});
  }

  Future<AirmiusJson> guardianChildren({int page = 1, int perPage = 20}) =>
      _json(
        'GET',
        '/api/v1/guardian/children',
        query: {'page': '$page', 'per_page': '$perPage'},
      );

  Future<AirmiusJson> guardianChildOverview(int childId) =>
      _json('GET', '/api/v1/guardian/children/$childId');

  Future<AirmiusJson> approveGuardianChild(int childId) =>
      _json('POST', '/api/v1/guardian/children/$childId/approve');

  Future<AirmiusJson> revokeGuardianChild(int childId) =>
      _json('POST', '/api/v1/guardian/children/$childId/revoke');

  Future<AirmiusJson> rejectGuardianChild(int childId) =>
      _json('POST', '/api/v1/guardian/children/$childId/reject');

  Future<AirmiusJson> resendGuardianChildConsent(int childId) =>
      _json('POST', '/api/v1/guardian/children/$childId/resend');

  Future<AirmiusJson> guardianInvitations({int page = 1, int perPage = 20}) =>
      _json(
        'GET',
        '/api/v1/guardian/invitations',
        query: {'page': '$page', 'per_page': '$perPage'},
      );

  Future<AirmiusJson> acceptGuardianInvitation(
    int relationshipId, {
    required String requestId,
  }) => _json(
    'POST',
    '/api/v1/guardian/invitations/$relationshipId/accept',
    body: {'request_id': requestId},
    headers: {'Idempotency-Key': requestId},
  );

  Future<AirmiusJson> declineGuardianInvitation(
    int relationshipId, {
    required String requestId,
  }) => _json(
    'POST',
    '/api/v1/guardian/invitations/$relationshipId/decline',
    body: {'request_id': requestId},
    headers: {'Idempotency-Key': requestId},
  );

  Future<AirmiusJson> guardianConsentStatus() =>
      _json('GET', '/api/v1/guardian/consent');

  Future<AirmiusJson> resendOwnGuardianConsent() =>
      _json('POST', '/api/v1/guardian/consent/resend');

  Future<AirmiusJson> sportIntegrations() =>
      _json('GET', '/api/v1/sport-integrations');

  Future<AirmiusJson> requestSportIntegration(String provider) => _json(
    'POST',
    '/api/v1/sport-integrations/${Uri.encodeComponent(provider)}/request',
  );

  Future<AirmiusJson> syncSportIntegration(int accountId) =>
      _json('POST', '/api/v1/sport-integrations/accounts/$accountId/sync');

  Future<AirmiusJson> disconnectSportIntegration(int accountId) =>
      _json('DELETE', '/api/v1/sport-integrations/accounts/$accountId');

  Future<AirmiusJson> importSportActivity({
    required String provider,
    required String externalId,
    required String startedAt,
    String? title,
    String? activityType,
    int? durationSeconds,
    int? distanceMeters,
    int? calories,
    String? endedAt,
    Map<String, dynamic>? summary,
    List<Map<String, dynamic>>? samples,
  }) => _json(
    'POST',
    '/api/v1/sport-integrations/activities/import',
    body: {
      'provider': provider,
      'external_id': externalId,
      'started_at': startedAt,
      'title': ?title,
      'activity_type': ?activityType,
      'duration_seconds': ?durationSeconds,
      'distance_meters': ?distanceMeters,
      'calories': ?calories,
      'ended_at': ?endedAt,
      'summary': ?summary,
      'samples': ?samples,
    },
  );

  Future<AirmiusJson> updateSportActivity(int activityId, String title) =>
      _json(
        'PUT',
        '/api/v1/sport-integrations/activities/$activityId',
        body: {'title': title},
      );

  Future<AirmiusJson> deleteSportActivity(int activityId) =>
      _json('DELETE', '/api/v1/sport-integrations/activities/$activityId');

  Future<AirmiusJson> search(String query) =>
      _json('GET', '/api/v1/search', query: {'q': query, 'module_links': '2'});

  Future<AirmiusJson> savedViews(String workspace) =>
      _json('GET', '/api/v1/saved-views', query: {'workspace': workspace});

  Future<AirmiusJson> createSavedView({
    required String workspace,
    required String name,
    required AirmiusJson configuration,
    bool isFavorite = true,
  }) => _json(
    'POST',
    '/api/v1/saved-views',
    body: {
      'workspace': workspace,
      'name': name,
      'configuration': configuration,
      'is_favorite': isFavorite,
    },
  );

  Future<AirmiusJson> renameSavedView(int savedViewId, String name) =>
      _json('PUT', '/api/v1/saved-views/$savedViewId', body: {'name': name});

  Future<void> deleteSavedView(int savedViewId) async {
    await _json('DELETE', '/api/v1/saved-views/$savedViewId');
  }

  Future<AirmiusJson> sports() => _json('GET', '/api/v1/sports');

  Future<AirmiusJson> submitRoleApplication({
    required String type,
    String? message,
    AirmiusJson? applicationData,
  }) => _json(
    'POST',
    '/api/v1/role-applications',
    body: {
      'type': type,
      if (message != null && message.trim().isNotEmpty)
        'message': message.trim(),
      if (applicationData != null && applicationData.isNotEmpty)
        'application_data': applicationData,
    },
  );

  Future<AirmiusJson> roleApplications() =>
      _json('GET', '/api/v1/role-applications');

  Future<AirmiusJson> withdrawRoleApplication(int applicationId) =>
      _json('DELETE', '/api/v1/role-applications/$applicationId');

  Future<AirmiusJson> clubs({String? query, bool mine = false}) => _json(
    'GET',
    '/api/v1/clubs',
    query: {
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (mine) 'mine': '1',
    },
  );

  Future<AirmiusJson> createClub(AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs', body: payload);
  Future<AirmiusJson> updateClub(int clubId, AirmiusJson payload) =>
      _json('PUT', '/api/v1/clubs/$clubId', body: payload);
  Future<AirmiusJson> deleteClub(
    int clubId, {
    String? confirmation,
    String? code,
  }) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId',
    body: {'confirmation': ?confirmation, 'code': ?code},
  );
  Future<AirmiusJson> requestClubDeletionCode(int clubId, String identity) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/deletion-code',
        body: {'identity': identity},
      );
  Future<AirmiusJson> confirmClubDeletionArchive(int clubId) => _json(
    'POST',
    '/api/v1/clubs/$clubId/deletion-archive-confirmation',
    body: {'archive_confirmed': true},
  );
  Future<AirmiusJson> clubDeletionStatus(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/deletion');
  Future<AirmiusJson> cancelClubDeletion(int clubId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/deletion');
  Future<AirmiusJson> clubInvoice(int clubId, int invoiceId) =>
      _json('GET', '/api/v1/clubs/$clubId/billing/invoices/$invoiceId');

  Future<AirmiusJson> clubDetail(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId');

  Future<AirmiusJson> clubMasterDataChangeRequests(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/master-data-change-requests');

  Future<AirmiusJson> createClubMasterDataChangeRequest(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/master-data-change-requests',
    body: payload,
  );

  Future<AirmiusJson> approveClubMasterDataChangeRequest(
    int clubId,
    int requestId, {
    String? reviewNote,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/master-data-change-requests/$requestId/approve',
    body: reviewNote != null && reviewNote.trim().isNotEmpty
        ? {'review_note': reviewNote.trim()}
        : const {},
  );

  Future<AirmiusJson> rejectClubMasterDataChangeRequest(
    int clubId,
    int requestId, {
    String? reviewNote,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/master-data-change-requests/$requestId/reject',
    body: reviewNote != null && reviewNote.trim().isNotEmpty
        ? {'review_note': reviewNote.trim()}
        : const {},
  );

  Future<AirmiusJson> clubVolunteerProfile(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/volunteer-profile');

  Future<AirmiusJson> clubVolunteerCandidates(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/volunteer-candidates');

  Future<AirmiusJson> updateClubVolunteerProfile(
    int clubId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/volunteer-profile', body: payload);

  Future<AirmiusJson> clubOrganization(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/organization');

  Future<AirmiusJson> clubAccessHandoverReviews(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/access-handover-reviews');

  Future<AirmiusJson> proposeClubAccessHandover(
    int clubId,
    int reviewId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/access-handover-reviews/$reviewId/propose',
    body: payload,
  );

  Future<AirmiusJson> approveClubAccessHandover(int clubId, int reviewId) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/access-handover-reviews/$reviewId/approve',
      );

  Future<AirmiusJson> saveClubOrganizationUnit(
    int clubId,
    String type,
    AirmiusJson payload, {
    int? id,
  }) {
    return _json(
      id == null ? 'POST' : 'PUT',
      id == null
          ? _clubOrganizationCollectionPath(clubId, type)
          : _clubOrganizationItemPath(clubId, type, id),
      body: payload,
    );
  }

  Future<AirmiusJson> deleteClubOrganizationUnit(
    int clubId,
    String type,
    int id,
  ) {
    return _json('DELETE', _clubOrganizationItemPath(clubId, type, id));
  }

  String _clubOrganizationCollectionPath(int clubId, String type) =>
      switch (type) {
        'departments' => '/api/v1/clubs/$clubId/organization/departments',
        'locations' => '/api/v1/clubs/$clubId/organization/locations',
        'training-groups' =>
          '/api/v1/clubs/$clubId/organization/training-groups',
        _ => throw ArgumentError.value(type, 'type'),
      };

  String _clubOrganizationItemPath(int clubId, String type, int id) =>
      switch (type) {
        'departments' => '/api/v1/clubs/$clubId/organization/departments/$id',
        'locations' => '/api/v1/clubs/$clubId/organization/locations/$id',
        'training-groups' =>
          '/api/v1/clubs/$clubId/organization/training-groups/$id',
        _ => throw ArgumentError.value(type, 'type'),
      };

  Future<AirmiusJson> clubGovernance(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/governance');

  Future<AirmiusJson> clubGovernanceMeetings(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/governance/meetings');

  Future<AirmiusJson> clubGovernanceMeeting(int clubId, int meetingId) =>
      _json('GET', '/api/v1/clubs/$clubId/governance/meetings/$meetingId');

  Future<AirmiusJson> saveClubGovernanceMeeting(
    int clubId,
    AirmiusJson payload, {
    int? meetingId,
  }) => _json(
    meetingId == null ? 'POST' : 'PUT',
    '/api/v1/clubs/$clubId/governance/meetings${meetingId == null ? '' : '/$meetingId'}',
    body: payload,
  );

  Future<AirmiusJson> updateClubGovernanceMeetingDelivery(
    int clubId,
    int meetingId,
    int recipientId,
    AirmiusJson payload,
  ) => _json(
    'PATCH',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/recipients/$recipientId/delivery',
    body: payload,
  );

  Future<AirmiusJson> addClubGovernanceAttendee(
    int clubId,
    int meetingId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/attendees',
    body: payload,
  );

  Future<AirmiusJson> updateClubGovernancePresence(
    int clubId,
    int meetingId,
    int recipientId,
    bool present,
  ) => _json(
    'PATCH',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/recipients/$recipientId/presence',
    body: {'was_present': present},
  );

  Future<AirmiusJson> deleteClubGovernanceDecision(
    int clubId,
    int meetingId,
    int decisionId,
  ) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/decisions/$decisionId',
  );

  Future<AirmiusJson> createClubGovernanceDecision(
    int clubId,
    int meetingId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/decisions',
    body: payload,
  );

  Future<AirmiusJson> voteClubGovernanceDecision(
    int clubId,
    int meetingId,
    int decisionId,
    int recipientId,
    String choice,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/decisions/$decisionId/vote',
    body: {'recipient_id': recipientId, 'choice': choice},
  );

  Future<AirmiusJson> closeClubGovernanceDecision(
    int clubId,
    int meetingId,
    int decisionId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/governance/meetings/$meetingId/decisions/$decisionId/close',
  );

  Future<AirmiusJson> saveClubGovernanceBody(
    int clubId,
    AirmiusJson payload, {
    int? bodyId,
  }) => _json(
    bodyId == null ? 'POST' : 'PUT',
    bodyId == null
        ? '/api/v1/clubs/$clubId/governance/bodies'
        : '/api/v1/clubs/$clubId/governance/bodies/$bodyId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubGovernanceBody(int clubId, int bodyId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/governance/bodies/$bodyId');

  Future<AirmiusJson> saveClubGovernanceAssignment(
    int clubId,
    int bodyId,
    AirmiusJson payload, {
    int? assignmentId,
  }) => _json(
    assignmentId == null ? 'POST' : 'PUT',
    assignmentId == null
        ? '/api/v1/clubs/$clubId/governance/bodies/$bodyId/assignments'
        : '/api/v1/clubs/$clubId/governance/bodies/$bodyId/assignments/$assignmentId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubGovernanceAssignment(
    int clubId,
    int bodyId,
    int assignmentId,
  ) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/governance/bodies/$bodyId/assignments/$assignmentId',
  );

  Future<AirmiusJson> clubSurveys(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/surveys');

  Future<AirmiusJson> createClubSurvey(int clubId, AirmiusJson body) =>
      _json('POST', '/api/v1/clubs/$clubId/surveys', body: body);

  Future<AirmiusJson> updateClubSurvey(
    int clubId,
    int surveyId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/clubs/$clubId/surveys/$surveyId', body: body);

  Future<AirmiusJson> deleteClubSurvey(int clubId, int surveyId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/surveys/$surveyId');

  Future<AirmiusJson> voteClubSurvey(int clubId, int surveyId, int optionId) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/surveys/$surveyId/vote',
        body: {'option_id': optionId},
      );

  Future<AirmiusJson> closeClubSurvey(int clubId, int surveyId) =>
      _json('POST', '/api/v1/clubs/$clubId/surveys/$surveyId/close');

  Future<AirmiusJson> clubSepaBatches(int clubId, {int page = 1}) => _json(
    'GET',
    '/api/v1/clubs/$clubId/sepa-batches',
    query: {'page': '$page'},
  );

  Future<AirmiusJson> clubSepaInvoiceChoices(int clubId, int beforeId) => _json(
    'GET',
    '/api/v1/clubs/$clubId/sepa-batches',
    query: {'invoice_before': '$beforeId'},
  );

  Future<AirmiusJson> createClubSepaBatch(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/sepa-batches', body: payload);

  Future<AirmiusJson> setClubSepaApprovalMode(int clubId, String mode) => _json(
    'POST',
    '/api/v1/clubs/$clubId/sepa-approval-settings',
    body: {'approval_mode': mode, 'confirmed': true},
  );

  Future<AirmiusJson> updateClubSepaBatch(
    int clubId,
    int batchId,
    String action,
    AirmiusJson payload,
  ) {
    final path = switch (action) {
      'approve' => '/api/v1/clubs/$clubId/sepa-batches/$batchId/approve',
      'notice' => '/api/v1/clubs/$clubId/sepa-batches/$batchId/notice',
      'cancel' => '/api/v1/clubs/$clubId/sepa-batches/$batchId/cancel',
      'prepare_notices' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/notices',
      'send_notices' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/notices/send',
      _ => throw ArgumentError.value(action),
    };
    return _json('POST', path, body: payload);
  }

  Future<String> exportClubSepaBatch(int clubId, int batchId) async {
    final path = '/api/v1/clubs/$clubId/sepa-batches/$batchId/export';
    final response = await transport.send(
      AirmiusApiRequest(method: 'POST', path: path, headers: _headers),
    );
    if (!response.ok) {
      throw AirmiusApiException(
        statusCode: response.statusCode,
        body: response.body,
        path: path,
      );
    }
    return response.body;
  }

  Future<AirmiusJson> recordClubSepaResult(
    int clubId,
    int batchId,
    int itemId,
    String action,
    AirmiusJson payload,
  ) {
    final path = switch (action) {
      'settle' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/settle',
      'return' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/return',
      'retry' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/retry',
      'fee' => '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/fee',
      'fee-corrections' =>
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/fee-corrections',
      _ => throw ArgumentError.value(action),
    };
    return _json('POST', path, body: payload);
  }

  Future<AirmiusJson> clubSepaFeeOptions(
    int clubId,
    int batchId,
    int itemId, {
    String query = '',
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/fee-options',
    query: {'q': query, 'page': '$page'},
  );

  Future<AirmiusJson> recordClubSepaFeeRecharge(
    int clubId,
    int batchId,
    int itemId,
    String action,
    AirmiusJson payload, {
    int? proposalId,
    int? voidRequestId,
    int? creditRequestId,
  }) {
    final base =
        '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/fee-recharges';
    final path = switch (action) {
      'propose' when proposalId == null && voidRequestId == null => base,
      'cancel' when proposalId != null && voidRequestId == null =>
        '$base/$proposalId/cancel',
      'approve' when proposalId != null && voidRequestId == null =>
        '$base/$proposalId/approve',
      'request_void' when proposalId != null && voidRequestId == null =>
        '$base/$proposalId/void-requests',
      'approve_void' when proposalId != null && voidRequestId != null =>
        '$base/$proposalId/void-requests/$voidRequestId/approve',
      'withdraw_void' when proposalId != null && voidRequestId != null =>
        '$base/$proposalId/void-requests/$voidRequestId/withdraw',
      'request_credit'
          when proposalId != null &&
              voidRequestId == null &&
              creditRequestId == null =>
        '$base/$proposalId/credit-requests',
      'approve_credit' when proposalId != null && creditRequestId != null =>
        '$base/$proposalId/credit-requests/$creditRequestId/approve',
      'withdraw_credit' when proposalId != null && creditRequestId != null =>
        '$base/$proposalId/credit-requests/$creditRequestId/withdraw',
      'refund' when proposalId != null && creditRequestId != null =>
        '$base/$proposalId/credit-requests/$creditRequestId/refund',
      _ => throw ArgumentError.value(action),
    };
    return _json('POST', path, body: payload);
  }

  Future<AirmiusJson> clubSepaFeeRechargeCreditDocumentLink(
    int clubId,
    int batchId,
    int itemId,
    int proposalId,
    int creditRequestId,
  ) => _json(
    'GET',
    '/api/v1/clubs/$clubId/sepa-batches/$batchId/items/$itemId/fee-recharges/$proposalId/credit-requests/$creditRequestId/document-link',
  );

  Future<AirmiusJson> clubAnnouncements(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/announcements');

  Future<AirmiusJson> clubAnnouncement(int clubId, int announcementId) =>
      _json('GET', '/api/v1/clubs/$clubId/announcements/$announcementId');

  Future<AirmiusJson> createClubAnnouncement(int clubId, AirmiusJson body) =>
      _json('POST', '/api/v1/clubs/$clubId/announcements', body: body);

  Future<AirmiusJson> updateClubAnnouncement(
    int clubId,
    int id,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/clubs/$clubId/announcements/$id', body: body);

  Future<AirmiusJson> publishClubAnnouncement(int clubId, int id) =>
      _json('POST', '/api/v1/clubs/$clubId/announcements/$id/publish');

  Future<AirmiusJson> deleteClubAnnouncement(int clubId, int id) =>
      _json('DELETE', '/api/v1/clubs/$clubId/announcements/$id');

  Future<AirmiusJson> acknowledgeClubAnnouncement(
    int clubId,
    int announcementId,
  ) =>
      _json('POST', '/api/v1/clubs/$clubId/announcements/$announcementId/read');

  Future<AirmiusJson> generateCommunicationDraft(AirmiusJson body) =>
      _json('POST', '/api/v1/ai/communication-drafts', body: body);

  Future<AirmiusJson> updateClubMembershipSettings(
    int clubId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/membership/settings', body: payload);
  Future<AirmiusJson> createClubMembershipType(
    int clubId,
    AirmiusJson payload,
  ) => _json('POST', '/api/v1/clubs/$clubId/membership/types', body: payload);
  Future<AirmiusJson> updateClubMembershipType(
    int clubId,
    int typeId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership/types/$typeId',
    body: payload,
  );

  Future<AirmiusJson> clubYearPeriods(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/year-periods');

  Future<AirmiusJson> clubServiceHours(int clubId, int periodId) => _json(
    'GET',
    '/api/v1/clubs/$clubId/service-hours',
    query: {'period_id': '$periodId'},
  );

  Future<AirmiusJson> clubServiceHourPeriods(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/service-hours/periods');

  Future<AirmiusJson> updateClubServiceHourRecord(
    int clubId,
    int recordId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/service-hour-records/$recordId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubServiceHourRecord(int clubId, int recordId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/service-hour-records/$recordId');

  Future<AirmiusJson> respondToClubServiceHourRecord(
    int clubId,
    int recordId,
    String decision, {
    String? reason,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/service-hour-records/$recordId/member-response',
    body: {
      'decision': decision,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    },
  );

  Future<AirmiusJson> writeClubServiceHours(
    int clubId,
    String resource,
    AirmiusJson payload,
  ) {
    late final String path;
    if (resource == 'service-hour-requirements') {
      path = '/api/v1/clubs/$clubId/service-hour-requirements';
    } else if (resource == 'service-hour-records') {
      path = '/api/v1/clubs/$clubId/service-hour-records';
    } else if (resource == 'service-hour-exemptions') {
      path = '/api/v1/clubs/$clubId/service-hour-exemptions';
    } else if (RegExp(
      r'^service-hour-requirements/\d+/lock$',
    ).hasMatch(resource)) {
      final requirementId = resource.split('/')[1];
      path =
          '/api/v1/clubs/$clubId/service-hour-requirements/$requirementId/lock';
    } else if (RegExp(
      r'^service-hour-records/\d+/confirm$',
    ).hasMatch(resource)) {
      final recordId = resource.split('/')[1];
      path = '/api/v1/clubs/$clubId/service-hour-records/$recordId/confirm';
    } else if (RegExp(
      r'^service-hour-records/\d+/unconfirm$',
    ).hasMatch(resource)) {
      final recordId = resource.split('/')[1];
      path = '/api/v1/clubs/$clubId/service-hour-records/$recordId/unconfirm';
    } else if (RegExp(
      r'^service-hour-records/\d+/member-response$',
    ).hasMatch(resource)) {
      final recordId = resource.split('/')[1];
      path =
          '/api/v1/clubs/$clubId/service-hour-records/$recordId/member-response';
    } else if (RegExp(
      r'^service-hour-records/\d+/corrections$',
    ).hasMatch(resource)) {
      final recordId = resource.split('/')[1];
      path = '/api/v1/clubs/$clubId/service-hour-records/$recordId/corrections';
    } else {
      throw ArgumentError.value(resource);
    }
    return _json('POST', path, body: payload);
  }

  Future<AirmiusJson> clubFinanceWorkspace(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/finance-workspace');

  Future<AirmiusJson> clubFundingPrograms(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/funding-programs');

  Future<AirmiusJson> saveClubFundingProgram(
    int clubId,
    AirmiusJson payload, {
    int? programId,
  }) => _json(
    programId == null ? 'POST' : 'PUT',
    programId == null
        ? '/api/v1/clubs/$clubId/funding-programs'
        : '/api/v1/clubs/$clubId/funding-programs/$programId',
    body: payload,
  );

  Future<AirmiusJson> transitionClubFundingProgram(
    int clubId,
    int programId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/funding-programs/$programId/status',
    body: payload,
  );

  Future<AirmiusJson> clubFinanceList(int clubId, String resource) {
    if (!['budgets', 'procurements'].contains(resource)) {
      throw ArgumentError.value(resource);
    }
    return _json('GET', _clubFinancePath(clubId, resource));
  }

  Future<AirmiusJson> clubFinanceWrite(
    int clubId,
    String method,
    String resource,
    AirmiusJson payload,
  ) => _json(method, _clubFinancePath(clubId, resource), body: payload);

  String _clubFinancePath(int clubId, String resource) {
    final valid = RegExp(
      r'^(budgets(/\d+(/approval)?)?|procurements(/\d+/(approval|order|receipts(/\d+/payment)?))?|money-accounts|money-transfers|finance-scopes/(invoice|payment)/\d+|finance-references/(project|cost-center)|year-periods/\d+/finance-close)$',
    );
    if (!valid.hasMatch(resource)) throw ArgumentError.value(resource);
    final root = '/api/v1/clubs/$clubId';
    return '$root/$resource';
  }

  Future<AirmiusJson> clubYearPeriodReport(
    int clubId, {
    required String type,
    required Object periodId,
  }) => _json(
    'GET',
    '/api/v1/clubs/$clubId/year-periods/report',
    query: {'type': type, 'period_id': '$periodId'},
  );

  Future<AirmiusJson> saveClubYearPeriod(
    int clubId,
    AirmiusJson payload, {
    int? periodId,
  }) => _json(
    periodId == null ? 'POST' : 'PUT',
    periodId == null
        ? '/api/v1/clubs/$clubId/year-periods'
        : '/api/v1/clubs/$clubId/year-periods/$periodId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubYearPeriod(int clubId, int periodId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/year-periods/$periodId');

  Future<AirmiusJson> clubPolicyDocuments(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/policy-documents');

  Future<AirmiusJson> saveClubPolicyDocument(
    int clubId,
    AirmiusJson payload, {
    int? documentId,
  }) => _json(
    documentId == null ? 'POST' : 'PUT',
    documentId == null
        ? '/api/v1/clubs/$clubId/policy-documents'
        : '/api/v1/clubs/$clubId/policy-documents/$documentId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubPolicyDocument(int clubId, int documentId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/policy-documents/$documentId');

  Future<AirmiusJson> clubMetadata(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/metadata');

  Future<AirmiusJson> saveClubMetadataCustomField(
    int clubId,
    AirmiusJson payload, {
    int? fieldId,
  }) => _json(
    fieldId == null ? 'POST' : 'PUT',
    fieldId == null
        ? '/api/v1/clubs/$clubId/metadata/custom-fields'
        : '/api/v1/clubs/$clubId/metadata/custom-fields/$fieldId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubMetadataCustomField(int clubId, int fieldId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/metadata/custom-fields/$fieldId');

  Future<AirmiusJson> saveClubMetadataCategory(
    int clubId,
    AirmiusJson payload, {
    int? categoryId,
  }) => _json(
    categoryId == null ? 'POST' : 'PUT',
    categoryId == null
        ? '/api/v1/clubs/$clubId/metadata/categories'
        : '/api/v1/clubs/$clubId/metadata/categories/$categoryId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubMetadataCategory(int clubId, int categoryId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/metadata/categories/$categoryId');

  Future<AirmiusJson> saveClubMetadataNumberRange(
    int clubId,
    AirmiusJson payload, {
    int? numberRangeId,
  }) => _json(
    numberRangeId == null ? 'POST' : 'PUT',
    numberRangeId == null
        ? '/api/v1/clubs/$clubId/metadata/number-ranges'
        : '/api/v1/clubs/$clubId/metadata/number-ranges/$numberRangeId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubMetadataNumberRange(
    int clubId,
    int numberRangeId,
  ) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/metadata/number-ranges/$numberRangeId',
  );

  Future<AirmiusJson> setClubMetadataNumberRangeDefault(
    int clubId,
    int numberRangeId, {
    required bool enabled,
  }) => _json(
    enabled ? 'PUT' : 'DELETE',
    '/api/v1/clubs/$clubId/metadata/number-ranges/$numberRangeId/default',
  );

  Future<AirmiusJson> clubMetadataSubject(
    int clubId,
    String subjectType,
    int subjectId,
  ) => _json(
    'GET',
    '/api/v1/clubs/$clubId/metadata/subjects/$subjectType/$subjectId',
  );

  Future<AirmiusJson> saveClubMetadataSubject(
    int clubId,
    String subjectType,
    int subjectId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/metadata/subjects/$subjectType/$subjectId',
    body: payload,
  );
  Future<AirmiusJson> createClubContributionRule(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership/contribution-rules',
    body: payload,
  );
  Future<AirmiusJson> updateClubContributionRule(
    int clubId,
    int ruleId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership/contribution-rules/$ruleId',
    body: payload,
  );
  Future<AirmiusJson> recordClubMembershipPayment(
    int clubId,
    int invoiceId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-invoices/$invoiceId/payments',
    body: payload,
  );
  Future<AirmiusJson> recordClubDonation(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/donations', body: payload);
  Future<AirmiusJson> recordClubPrepayment(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/prepayments', body: payload);
  Future<AirmiusJson> updateClubPayment(
    int clubId,
    int paymentId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/payments/$paymentId', body: payload);
  Future<AirmiusJson> createClubFinanceEntry(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/finance-entries', body: payload);
  Future<AirmiusJson> updateClubFinanceEntry(
    int clubId,
    int entryId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/finance-entries/$entryId',
    body: payload,
  );
  Future<AirmiusJson> confirmClubReceiptUpload(
    int clubId,
    int receiptUploadId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/receipt-uploads/$receiptUploadId/confirm',
    body: payload,
  );
  Future<AirmiusJson> clubTasks(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/tasks');

  Future<AirmiusJson> workAutomationClubs() =>
      _json('GET', '/api/v1/work-automation-clubs');

  Future<AirmiusJson> workAutomationJobs(
    int clubId, {
    String? status,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/clubs/$clubId/work-automation-jobs',
    query: {
      'page': '$page',
      if (status != null && status.isNotEmpty) 'status': status,
    },
  );

  Future<AirmiusJson> workAutomationJob(int clubId, int jobId) =>
      _json('GET', '/api/v1/clubs/$clubId/work-automation-jobs/$jobId');

  Future<AirmiusJson> workAutomationRecipients(
    int clubId,
    List<String> roles,
    List<int> userIds,
    bool includeCreator,
  ) => _json(
    'GET',
    '/api/v1/clubs/$clubId/work-automation-recipients',
    query: {
      for (var i = 0; i < roles.length; i++) 'recipient_roles[$i]': roles[i],
      for (var i = 0; i < userIds.length; i++)
        'recipient_user_ids[$i]': '${userIds[i]}',
      'include_creator': includeCreator ? '1' : '0',
    },
  );

  Future<AirmiusJson> createWorkAutomationJob(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/work-automation-jobs',
    body: payload,
  );

  Future<AirmiusJson> retryWorkAutomationJob(
    int clubId,
    int jobId,
    int attempts,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/work-automation-jobs/$jobId/retry',
    body: {'expected_attempts': attempts},
  );

  Future<AirmiusJson> updateWorkAutomationJob(
    int clubId,
    int jobId,
    AirmiusJson payload,
  ) => _json(
    'PATCH',
    '/api/v1/clubs/$clubId/work-automation-jobs/$jobId',
    body: payload,
  );

  Future<AirmiusJson> deleteWorkAutomationJob(int clubId, int jobId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/work-automation-jobs/$jobId');

  Future<AirmiusJson> myClubTasks() => _json('GET', '/api/v1/tasks');

  Future<AirmiusJson> createClubTask(
    int clubId,
    Object payload, {
    String? idempotencyKey,
  }) {
    final body = payload is String
        ? <String, dynamic>{'title': payload}
        : payload as AirmiusJson;
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/tasks',
      headers: {'Idempotency-Key': ?idempotencyKey},
      body: body,
    );
  }

  Future<AirmiusJson> updateClubTask(
    int clubId,
    int taskId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/tasks/$taskId', body: payload);

  Future<AirmiusJson> updateClubTaskProgress(
    int clubId,
    int taskId,
    String status, {
    String? expectedStatus,
  }) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/tasks/$taskId/progress',
    body: {'status': status, 'expected_status': ?expectedStatus},
  );

  Future<AirmiusJson> acceptClubTaskAssignment(int clubId, int taskId) =>
      _json('POST', '/api/v1/clubs/$clubId/tasks/$taskId/assignment/accept');

  Future<AirmiusJson> declineClubTaskAssignment(int clubId, int taskId) =>
      _json('POST', '/api/v1/clubs/$clubId/tasks/$taskId/assignment/decline');

  Future<AirmiusJson> leaveClubTask(int clubId, int taskId) =>
      _json('POST', '/api/v1/clubs/$clubId/tasks/$taskId/leave');

  Future<AirmiusJson> commentClubTask(
    int clubId,
    int taskId,
    String body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/tasks/$taskId/comments',
    headers: {'Idempotency-Key': ?idempotencyKey},
    body: {'body': body},
  );

  Future<AirmiusJson> deleteClubTaskAttachment(
    int clubId,
    int taskId,
    int fileId,
  ) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/tasks/$taskId/attachments/$fileId',
  );

  Future<AirmiusJson> deleteClubTask(
    int clubId,
    int taskId, {
    String? revision,
  }) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/tasks/$taskId',
    body: revision == null ? null : {'revision': revision},
  );

  Future<AirmiusJson> clubStaffScheduling(
    int clubId, {
    required DateTime from,
    required DateTime to,
  }) => _json(
    'GET',
    '/api/v1/clubs/$clubId/staff-scheduling',
    query: {
      'from': from.toUtc().toIso8601String(),
      'to': to.toUtc().toIso8601String(),
    },
  );

  Future<AirmiusJson> createClubStaffShift(int clubId, AirmiusJson payload) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/staff-scheduling/assignments',
        body: payload,
      );

  Future<AirmiusJson> updateClubStaffShift(
    int clubId,
    int assignmentId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubStaffShift(int clubId, int assignmentId) =>
      _json(
        'DELETE',
        '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId',
      );

  Future<AirmiusJson> commentClubStaffShift(
    int clubId,
    int assignmentId,
    String message,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/comments',
    body: {'message': message},
  );

  Future<AirmiusJson> assignExternalMemberToClubStaffShift(
    int clubId,
    int assignmentId,
    int externalMemberId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/external-member',
    body: {'external_member_id': externalMemberId},
  );

  Future<AirmiusJson> offerAlternativeClubStaffShift(
    int clubId,
    int assignmentId,
    int targetUserId,
    int sourceAssignmentId, {
    String? note,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/alternative',
    body: {
      'target_user_id': targetUserId,
      'source_assignment_id': sourceAssignmentId,
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
    },
  );

  Future<AirmiusJson> joinClubStaffShift(int clubId, int assignmentId) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/signup',
  );

  Future<AirmiusJson> leaveClubStaffShift(
    int clubId,
    int assignmentId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/release',
  );

  Future<AirmiusJson> swapClubStaffShift(
    int clubId,
    int assignmentId,
    int targetUserId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/swap',
    body: {'target_user_id': targetUserId},
  );

  Future<AirmiusJson> substituteClubStaffShift(
    int clubId,
    int assignmentId,
    int substituteUserId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/assignments/$assignmentId/substitute',
    body: {'substitute_user_id': substituteUserId},
  );

  Future<AirmiusJson> respondClubStaffShiftChange(
    int clubId,
    int requestId,
    String decision,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/staff-scheduling/change-requests/$requestId/respond',
    body: {'decision': decision},
  );

  Future<AirmiusJson> inviteClubMember(int clubId, AirmiusJson payload) async {
    try {
      return await _json(
        'POST',
        '/api/v1/clubs/$clubId/members/invite',
        body: payload,
      );
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      final formResponse = await _sendClubMemberInviteForm(clubId, payload);
      if (formResponse != null) return formResponse;
      rethrow;
    }
  }

  Future<AirmiusJson> updateClubExternalMember(
    int clubId,
    int externalMemberId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId',
    body: payload,
  );

  Future<AirmiusJson> inviteClubExternalMember(
    int clubId,
    int externalMemberId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId/invite',
  );

  Future<AirmiusJson> mergeClubExternalMember(
    int clubId,
    int externalMemberId,
    int targetUserId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId/merge/$targetUserId',
    body: payload,
  );

  Future<AirmiusJson> createClubMemberTimelineEntry(
    int clubId,
    AirmiusJson payload,
  ) => _json('POST', '/api/v1/clubs/$clubId/member-timeline', body: payload);

  Future<void> deleteClubMemberTimelineEntry(int clubId, int entryId) async {
    await _json('DELETE', '/api/v1/clubs/$clubId/member-timeline/$entryId');
  }

  Future<AirmiusJson> removeClubExternalMember(
    int clubId,
    int externalMemberId, {
    required String reason,
  }) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId',
    body: {'reason': reason.trim()},
  );

  Future<AirmiusJson?> _sendClubMemberInviteForm(
    int clubId,
    AirmiusJson payload,
  ) {
    final sessionToken = token;
    if (sessionToken == null || sessionToken.isEmpty) return Future.value(null);

    return sendClubMemberInviteForm(
      baseUrl: baseUrl,
      token: sessionToken,
      locale: locale,
      clubId: clubId,
      payload: payload,
    );
  }

  Future<AirmiusJson> updateClubMemberRole(
    int clubId,
    int userId,
    String role,
  ) async {
    try {
      return await _json(
        'PUT',
        '/api/v1/clubs/$clubId/members/$userId/role',
        body: {'role': role},
      );
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      await _json(
        'PUT',
        '/clubs/$clubId/members/$userId',
        body: {
          'role': role,
          'roles': [role],
        },
      );
      final detail = await clubDetail(clubId);
      final data = detail['data'];
      return data is Map<String, dynamic> &&
              data['management'] is Map<String, dynamic>
          ? data['management'] as Map<String, dynamic>
          : detail;
    }
  }

  Future<AirmiusJson> memberQualifications(
    int clubId,
    String field,
    int id,
  ) => _json(
    'GET',
    '/api/v1/clubs/$clubId/member-qualifications',
    query: {field: '$id'},
  );

  Future<AirmiusJson> saveMemberQualification(
    int clubId,
    int? recordId,
    AirmiusJson payload,
  ) => _json(
    recordId == null ? 'POST' : 'PUT',
    '/api/v1/clubs/$clubId/member-qualifications${recordId == null ? '' : '/$recordId'}',
    body: payload,
  );

  Future<AirmiusJson> updateClubMemberStatuses(
    int clubId,
    String status,
    List<AirmiusJson> members,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership/statuses',
    body: {'membership_status': status, 'members': members},
  );

  Future<AirmiusJson> updateClubMember(
    int clubId,
    int userId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/members/$userId', body: payload);

  Future<AirmiusJson> clubMemberPermissions(int clubId, int userId) =>
      _json('GET', '/api/v1/clubs/$clubId/members/$userId/permissions');

  Future<AirmiusJson> updateClubMemberPermissions(
    int clubId,
    int userId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/members/$userId/permissions',
    body: payload,
  );

  Future<AirmiusJson> clubRoleDefinitions(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/role-definitions');

  Future<AirmiusJson> createClubRoleDefinition(
    int clubId,
    AirmiusJson payload,
  ) => _json('POST', '/api/v1/clubs/$clubId/role-definitions', body: payload);

  Future<AirmiusJson> updateClubRoleDefinition(
    int clubId,
    int roleId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/role-definitions/$roleId',
    body: payload,
  );

  Future<AirmiusJson> deleteClubRoleDefinition(int clubId, int roleId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/role-definitions/$roleId');

  Future<AirmiusJson> clubMemberRoleDefinitions(int clubId, int userId) =>
      _json('GET', '/api/v1/clubs/$clubId/members/$userId/role-definitions');

  Future<AirmiusJson> updateClubMemberRoleDefinitions(
    int clubId,
    int userId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/members/$userId/role-definitions',
    body: payload,
  );

  Future<AirmiusJson> clubPermissionDelegations(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/permission-delegations');

  Future<AirmiusJson> createClubPermissionDelegation(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/permission-delegations',
    body: payload,
  );

  Future<AirmiusJson> revokeClubPermissionDelegation(
    int clubId,
    int delegationId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/permission-delegations/$delegationId/revoke',
  );

  Future<AirmiusJson> removeClubMember(
    int clubId,
    int userId, {
    required String reason,
  }) => _json(
    'DELETE',
    '/api/v1/clubs/$clubId/members/$userId',
    body: {'reason': reason.trim()},
  );

  Future<AirmiusJson> generateClubMemberNumber(int clubId, int userId) =>
      _json('POST', '/api/v1/clubs/$clubId/members/$userId/member-number');

  Future<AirmiusJson> generateClubExternalMemberNumber(
    int clubId,
    int externalMemberId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId/member-number',
  );

  Future<AirmiusJson> createClubMemberInvoice(
    int clubId,
    int userId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/members/$userId/invoices',
    body: payload,
  );

  Future<AirmiusJson> createClubExternalMemberInvoice(
    int clubId,
    int externalMemberId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/external-members/$externalMemberId/invoices',
    body: payload,
  );

  Future<AirmiusJson> previewClubMembershipInvoiceRun(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-invoice-runs/preview',
    body: payload,
  );

  Future<AirmiusJson> createClubMembershipInvoiceRun(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-invoice-runs',
    body: payload,
  );

  Future<AirmiusJson> updateClubInvoiceStatus(
    int clubId,
    int invoiceId,
    String status, {
    String? cancellationAction,
  }) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership-invoices/$invoiceId/status',
    body: {'status': status, 'cancellation_action': ?cancellationAction},
  );

  Future<AirmiusJson> sendClubInvoiceReminder(int clubId, int invoiceId) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/membership-invoices/$invoiceId/reminder',
      );

  Future<AirmiusJson> replaceCancelledClubInvoice(int clubId, int invoiceId) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/membership-invoices/$invoiceId/replacement',
      );

  Future<AirmiusJson> updateClubSepaSettings(int clubId, AirmiusJson payload) =>
      _json(
        'PUT',
        '/api/v1/clubs/$clubId/membership/sepa-settings',
        body: payload,
      );

  Future<AirmiusJson> updateClubDatevSettings(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership/datev-settings',
    body: payload,
  );

  Future<AirmiusJson> confirmClubBankTransaction(
    int clubId,
    int transactionId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/bank-transactions/$transactionId/confirm',
  );

  Future<AirmiusJson> leaveClub(int clubId) =>
      _json('POST', '/api/v1/clubs/$clubId/leave');

  Future<AirmiusJson> objectToClubRemoval(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/removal-objections', body: payload);

  Future<AirmiusJson> memberRemoval(int id) =>
      _json('GET', '/api/v1/member-removals/$id');

  Future<AirmiusJson> legacyMemberRemoval(int id, {String? message}) => _json(
    message == null ? 'GET' : 'POST',
    '/api/v1/member-removal-notifications/$id',
    body: message == null ? null : {'message': message},
  );

  Future<AirmiusJson> respondToMemberRemoval(
    int id,
    String decision,
    String message,
  ) => _json(
    'POST',
    '/api/v1/member-removals/$id',
    body: {'decision': decision, 'message': message},
  );

  Future<AirmiusJson> requestClubMembershipPause(
    int clubId,
    AirmiusJson payload,
  ) => _json('POST', '/api/v1/clubs/$clubId/pause-requests', body: payload);

  Future<AirmiusJson> requestClubMembershipChange(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-change-requests',
    body: payload,
  );

  Future<AirmiusJson> requestClubMembershipTermination(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/termination-requests',
    body: payload,
  );

  Future<AirmiusJson> clubMemberCard(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/member-card');

  Future<AirmiusJson> rotateClubMemberCard(
    int clubId, {
    bool revokePrevious = false,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/member-card/rotate',
    body: {'revoke_previous': revokePrevious},
  );

  Future<AirmiusJson> updateClubMemberCardDesign(
    int clubId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/member-card/design', body: payload);

  Future<AirmiusJson> verifyClubMemberCard(int clubId, AirmiusJson payload) =>
      _json('POST', '/api/v1/clubs/$clubId/member-card/verify', body: payload);

  Future<AirmiusJson> clubInventory(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/inventory');

  Future<AirmiusJson> createClubInventoryItem(
    int clubId,
    AirmiusJson payload,
  ) => _json('POST', '/api/v1/clubs/$clubId/inventory', body: payload);

  Future<AirmiusJson> updateClubInventoryItem(
    int clubId,
    int itemId,
    AirmiusJson payload,
  ) => _json('PUT', '/api/v1/clubs/$clubId/inventory/$itemId', body: payload);

  Future<AirmiusJson> scanClubInventoryItem(int clubId, String qrToken) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/inventory/scan',
        body: {'qr_token': qrToken},
      );

  Future<AirmiusJson> reissueClubInventoryQr(int clubId, int itemId) =>
      _json('POST', '/api/v1/clubs/$clubId/inventory/$itemId/qr/reissue');

  Future<AirmiusJson> revokeClubInventoryQr(int clubId, int itemId) =>
      _json('POST', '/api/v1/clubs/$clubId/inventory/$itemId/qr/revoke');

  Future<AirmiusJson> recordClubInventoryMovement(
    int clubId,
    int itemId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/$itemId/movements',
    body: payload,
  );

  Future<AirmiusJson> reportClubInventoryDamage(
    int clubId,
    int itemId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/$itemId/damage-reports',
    body: payload,
  );

  Future<AirmiusJson> checkoutClubInventoryItem(
    int clubId,
    int itemId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/$itemId/checkout',
    body: payload,
  );

  Future<AirmiusJson> updateClubInventoryLoanRequest(
    int clubId,
    int loanId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/inventory/loans/$loanId/request',
    body: payload,
  );

  Future<AirmiusJson> cancelClubInventoryLoanRequest(int clubId, int loanId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/inventory/loans/$loanId/request');

  Future<AirmiusJson> approveClubInventoryLoan(int clubId, int loanId) =>
      _json('POST', '/api/v1/clubs/$clubId/inventory/loans/$loanId/approve');

  Future<AirmiusJson> rejectClubInventoryLoan(int clubId, int loanId) =>
      _json('POST', '/api/v1/clubs/$clubId/inventory/loans/$loanId/reject');

  Future<AirmiusJson> commentOnClubInventoryLoan(
    int clubId,
    int loanId,
    String message,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/loans/$loanId/comments',
    body: {'message': message},
  );

  Future<AirmiusJson> returnClubInventoryLoan(
    int clubId,
    int loanId, {
    String returnCondition = 'good',
    bool collateralReturned = false,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/loans/$loanId/return',
    body: {
      'return_condition': returnCondition,
      'collateral_returned': collateralReturned,
    },
  );

  Future<AirmiusJson> returnClubInventoryCollateral(int clubId, int loanId) =>
      _json(
        'POST',
        '/api/v1/clubs/$clubId/inventory/loans/$loanId/collateral/return',
      );

  Future<AirmiusJson> createClubInventoryMaintenance(
    int clubId,
    int itemId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/$itemId/maintenance',
    body: payload,
  );

  Future<AirmiusJson> createClubProcurementFromMaintenance(
    int clubId,
    int maintenanceId, {
    AirmiusJson payload = const {},
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/inventory/maintenance/$maintenanceId/procurement',
    body: payload,
  );

  Future<AirmiusJson> updateClubInventoryMaintenance(
    int clubId,
    int maintenanceId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/inventory/maintenance/$maintenanceId',
    body: payload,
  );

  Future<AirmiusJson> acceptClubExternalInvitation(
    String invitationToken,
  ) => _json(
    'POST',
    '/api/v1/club-external-invitations/${Uri.encodeComponent(invitationToken)}/accept',
  );

  Future<AirmiusJson> clubExternalInvitationByToken(
    String invitationToken,
  ) => _json(
    'GET',
    '/api/v1/club-external-invitations/${Uri.encodeComponent(invitationToken)}',
  );

  Future<AirmiusJson> declineClubExternalInvitation(
    String invitationToken,
  ) => _json(
    'POST',
    '/api/v1/club-external-invitations/${Uri.encodeComponent(invitationToken)}/decline',
  );

  Future<AirmiusJson> teams({
    int page = 1,
    int perPage = 50,
    int? clubId,
    String? choices,
  }) => _json(
    'GET',
    '/api/v1/teams',
    query: {
      'page': '$page',
      'per_page': '$perPage',
      if (clubId != null) 'club_id': '$clubId',
      'choices': ?choices,
    },
  );

  Future<AirmiusJson> teamDetail(int teamId) =>
      _json('GET', '/api/v1/teams/$teamId');
  Future<AirmiusJson> teamCompetitivenessInsights(int teamId) =>
      _json('GET', '/api/v1/teams/$teamId/competitiveness/insights');
  Future<AirmiusJson> createTeam(AirmiusJson payload) async {
    try {
      return await _json('POST', '/api/v1/teams', body: payload);
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      final formResponse = await _sendTeamCreateForm(payload);
      if (formResponse != null) return formResponse;
      rethrow;
    }
  }

  Future<AirmiusJson?> _sendTeamCreateForm(AirmiusJson payload) {
    final sessionToken = token;
    if (sessionToken == null || sessionToken.isEmpty) return Future.value(null);

    return sendTeamCreateForm(
      baseUrl: baseUrl,
      token: sessionToken,
      locale: locale,
      payload: payload,
    );
  }

  Future<AirmiusJson> updateTeam(int teamId, AirmiusJson payload) =>
      _json('PUT', '/api/v1/teams/$teamId', body: payload);
  Future<AirmiusJson> deleteTeam(int teamId) =>
      _json('DELETE', '/api/v1/teams/$teamId');
  Future<AirmiusJson> requestTeamJoin(int teamId) =>
      _json('POST', '/api/v1/teams/$teamId/join-requests');
  Future<AirmiusJson> approveTeamJoinRequest(
    int teamId,
    int requestId, {
    String role = 'Player',
  }) async {
    try {
      return await _json(
        'POST',
        '/api/v1/team-join-requests/$requestId/approve',
        body: {'role': role},
      );
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      try {
        return await _json(
          'POST',
          '/api/v1/teams/$teamId/join-requests/$requestId/approve',
          body: {'role': role},
        );
      } on AirmiusApiException catch (nestedError) {
        if (!_shouldTryTeamJoinFallback(nestedError)) rethrow;
        return _json(
          'POST',
          '/team-join-requests/$requestId/approve',
          body: {'role': role},
        );
      }
    }
  }

  Future<AirmiusJson> declineTeamJoinRequest(int teamId, int requestId) async {
    try {
      return await _json(
        'POST',
        '/api/v1/team-join-requests/$requestId/decline',
      );
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      try {
        return await _json(
          'POST',
          '/api/v1/teams/$teamId/join-requests/$requestId/decline',
        );
      } on AirmiusApiException catch (nestedError) {
        if (!_shouldTryTeamJoinFallback(nestedError)) rethrow;
        return _json('POST', '/team-join-requests/$requestId/decline');
      }
    }
  }

  bool _shouldTryTeamJoinFallback(AirmiusApiException error) =>
      error.statusCode == 0 ||
      error.statusCode == 404 ||
      error.statusCode == 405 ||
      error.statusCode == 599;

  Future<AirmiusJson> teamInvitations() =>
      _json('GET', '/api/v1/team-invitations');

  Future<AirmiusJson> inviteTeamMember(
    int teamId, {
    required String email,
    required String role,
  }) {
    return _json(
      'POST',
      '/api/v1/teams/$teamId/invite',
      body: {'email': email, 'role': role},
    );
  }

  Future<AirmiusJson> teamInvitation(int invitationId) =>
      _json('GET', '/api/v1/team-invitations/$invitationId');

  Future<AirmiusJson> teamInvitationByToken(String token) => _json(
    'GET',
    '/api/v1/team-invitations/token/${Uri.encodeComponent(token)}',
  );

  Future<AirmiusJson> acceptTeamInvitation(int invitationId) =>
      _json('POST', '/api/v1/team-invitations/$invitationId/accept');

  Future<AirmiusJson> acceptTeamInvitationByToken(String token) => _json(
    'POST',
    '/api/v1/team-invitations/token/${Uri.encodeComponent(token)}/accept',
  );

  Future<AirmiusJson> declineTeamInvitation(int invitationId) =>
      _json('POST', '/api/v1/team-invitations/$invitationId/decline');

  Future<AirmiusJson> declineTeamInvitationByToken(String token) => _json(
    'POST',
    '/api/v1/team-invitations/token/${Uri.encodeComponent(token)}/decline',
  );

  Future<AirmiusJson> respondToTeamRoleOffer(int offerId, String decision) =>
      _json('POST', '/api/v1/team-role-offers/$offerId/$decision');

  Future<AirmiusJson> updateTeamMemberRole(
    int teamId,
    int userId,
    String role,
  ) async {
    try {
      return await _json(
        'PUT',
        '/api/v1/teams/$teamId/members/$userId',
        body: {'role': role},
      );
    } on AirmiusApiException catch (error) {
      if (!_shouldTryTeamJoinFallback(error)) rethrow;
      return _json(
        'PUT',
        '/teams/$teamId/members/$userId',
        body: {'role': role},
      );
    }
  }

  Future<AirmiusJson> removeTeamMember(int teamId, int userId) =>
      _json('DELETE', '/api/v1/teams/$teamId/members/$userId');

  Future<AirmiusJson> teamAttendanceStats(int teamId, {int? days}) => _json(
    'GET',
    days == null
        ? '/api/v1/teams/$teamId/attendance-stats'
        : '/api/v1/teams/$teamId/attendance-stats?days=$days',
  );

  Future<AirmiusJson> teamPenalties(
    int teamId, {
    int? eventId,
    String? status,
    String? category,
    int? page,
  }) => _json(
    'GET',
    '/api/v1/teams/$teamId/penalties',
    query: {
      if (eventId != null) 'event_id': '$eventId',
      if (status != null && status.isNotEmpty) 'status': status,
      if (category != null && category.isNotEmpty) 'category': category,
      if (page != null && page > 1) 'page': '$page',
    },
  );

  Future<AirmiusJson> createTeamPenaltyRule(int teamId, AirmiusJson payload) {
    return _json('POST', '/api/v1/teams/$teamId/penalty-rules', body: payload);
  }

  Future<AirmiusJson> updateTeamPenaltyRule(
    int teamId,
    int ruleId,
    AirmiusJson payload,
  ) {
    return _json(
      'PUT',
      '/api/v1/teams/$teamId/penalty-rules/$ruleId',
      body: payload,
    );
  }

  Future<AirmiusJson> deactivateTeamPenaltyRule(int teamId, int ruleId) {
    return _json('DELETE', '/api/v1/teams/$teamId/penalty-rules/$ruleId');
  }

  Future<AirmiusJson> createTeamPenaltyFee(int teamId, AirmiusJson payload) {
    return _json('POST', '/api/v1/teams/$teamId/penalty-fees', body: payload);
  }

  Future<AirmiusJson> markTeamPenaltyFeePaid(
    int teamId,
    int feeId, {
    AirmiusJson? payload,
  }) {
    return _json(
      'POST',
      '/api/v1/teams/$teamId/penalty-fees/$feeId/paid',
      body: payload,
    );
  }

  Future<AirmiusJson> refundTeamPenaltyFee(
    int teamId,
    int feeId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/teams/$teamId/penalty-fees/$feeId/refund',
    body: payload,
  );

  Future<AirmiusJson> cancelTeamPenaltyFee(
    int teamId,
    int feeId, {
    String? cancelReason,
  }) {
    return _json(
      'POST',
      '/api/v1/teams/$teamId/penalty-fees/$feeId/cancel',
      body: cancelReason != null && cancelReason.trim().isNotEmpty
          ? {'cancel_reason': cancelReason.trim()}
          : null,
    );
  }

  Future<AirmiusJson> createClubMembershipRequest(
    int clubId,
    AirmiusJson payload,
  ) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests',
      body: payload,
    );
  }

  Future<AirmiusJson> clubMembershipRequests(int clubId, {int page = 1}) =>
      _json(
        'GET',
        '/api/v1/clubs/$clubId/membership-requests',
        query: {'page': '$page'},
      );

  Future<AirmiusJson> withdrawClubMembershipRequest(
    int clubId, {
    String type = 'membership',
  }) {
    return _json(
      'DELETE',
      '/api/v1/clubs/$clubId/membership-requests',
      query: {'type': type},
    );
  }

  Future<AirmiusJson> approveClubMembershipRequest(
    int clubId,
    int requestId, {
    String? reviewNote,
  }) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests/$requestId/approve',
      body: {
        if (reviewNote != null && reviewNote.trim().isNotEmpty)
          'review_note': reviewNote.trim(),
      },
    );
  }

  Future<AirmiusJson> declineClubMembershipRequest(
    int clubId,
    int requestId, {
    String? reviewNote,
  }) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests/$requestId/decline',
      body: {
        if (reviewNote != null && reviewNote.trim().isNotEmpty)
          'review_note': reviewNote.trim(),
      },
    );
  }

  Future<AirmiusJson> requestClubMembershipInformation(
    int clubId,
    int requestId, {
    required String message,
  }) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests/$requestId/request-information',
      body: {'message': message.trim()},
    );
  }

  Future<AirmiusJson> respondToClubMembershipInformation(
    int clubId,
    int requestId, {
    String? message,
    AirmiusJson applicationData = const {},
    AirmiusJson acceptedDocuments = const {},
  }) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests/$requestId/respond',
      body: {
        if (message != null && message.trim().isNotEmpty)
          'message': message.trim(),
        if (applicationData.isNotEmpty) 'application_data': applicationData,
        if (acceptedDocuments.isNotEmpty)
          'accepted_documents': acceptedDocuments,
      },
    );
  }

  Future<AirmiusJson> waitlistClubMembershipRequest(
    int clubId,
    int requestId, {
    String? reviewNote,
  }) {
    return _json(
      'POST',
      '/api/v1/clubs/$clubId/membership-requests/$requestId/waitlist',
      body: {
        if (reviewNote != null && reviewNote.trim().isNotEmpty)
          'review_note': reviewNote.trim(),
      },
    );
  }

  Future<AirmiusJson> clubMembershipProspects(
    int clubId, {
    int page = 1,
    String? status,
  }) => _json(
    'GET',
    '/api/v1/clubs/$clubId/membership-prospects',
    query: {
      'page': '$page',
      if (status != null && status.isNotEmpty) 'status': status,
    },
  );

  Future<AirmiusJson> createClubMembershipProspect(
    int clubId,
    AirmiusJson payload,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-prospects',
    body: payload,
  );

  Future<AirmiusJson> updateClubMembershipProspect(
    int clubId,
    int prospectId,
    AirmiusJson payload,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/membership-prospects/$prospectId',
    body: payload,
  );

  Future<AirmiusJson> archiveClubMembershipProspect(
    int clubId,
    int prospectId,
  ) => _json(
    'POST',
    '/api/v1/clubs/$clubId/membership-prospects/$prospectId/archive',
  );

  Future<AirmiusJson> membershipApplication(int applicationId) {
    return _json('GET', '/api/v1/membership-applications/$applicationId');
  }

  Future<AirmiusJson> withdrawMembershipApplication(int applicationId) {
    return _json(
      'POST',
      '/api/v1/membership-applications/$applicationId/withdraw',
    );
  }

  Future<AirmiusJson> uploadIntent({
    required String scope,
    required String fileName,
    required String mimeType,
  }) {
    return _json(
      'POST',
      '/api/v1/files/upload-intents',
      body: {'scope': scope, 'file_name': fileName, 'mime_type': mimeType},
    );
  }

  Future<AirmiusJson> clubPolicyFiles(int clubId, {int page = 1}) => _json(
    'GET',
    '/api/v1/uploads',
    query: {
      'scope': 'club',
      'club_id': '$clubId',
      'per_page': '100',
      'page': '$page',
    },
  );

  Future<AirmiusJson> fileWorkspace({
    String scope = 'user',
    int? folderId,
    int? clubId,
    int? teamId,
    int? eventId,
    String? search,
    String sort = 'name-asc',
    int page = 1,
    int perPage = 24,
  }) {
    return _json(
      'GET',
      '/api/v1/files',
      query: {
        'scope': scope,
        'sort': sort,
        'files_page': '$page',
        'folders_page': '$page',
        'per_page': '$perPage',
        if (folderId != null) 'folder_id': '$folderId',
        if (clubId != null) 'club_id': '$clubId',
        if (teamId != null) 'team_id': '$teamId',
        if (eventId != null) 'event_id': '$eventId',
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      },
    );
  }

  Future<AirmiusJson> createFolder({
    required String scope,
    required String name,
    int? parentId,
    int? clubId,
    int? teamId,
    int? eventId,
  }) {
    return _json(
      'POST',
      '/api/v1/files/folders',
      body: {
        'scope': scope,
        'name': name,
        'parent_id': ?parentId,
        'club_id': ?clubId,
        'team_id': ?teamId,
        'event_id': ?eventId,
      },
    );
  }

  Future<AirmiusJson> renameFolder(int folderId, String name) =>
      _json('PATCH', '/api/v1/files/folders/$folderId', body: {'name': name});

  Future<AirmiusJson> deleteFolder(int folderId) =>
      _json('DELETE', '/api/v1/files/folders/$folderId');

  Future<AirmiusJson> shareFolder(int folderId, int targetUserId) => _json(
    'POST',
    '/api/v1/files/folders/$folderId/share',
    body: {'target_id': targetUserId},
  );

  Future<AirmiusJson> renameFile(int fileId, String name) =>
      _json('PATCH', '/api/v1/uploads/$fileId', body: {'display_name': name});

  Future<AirmiusJson> deleteFile(int fileId) =>
      _json('DELETE', '/api/v1/uploads/$fileId');

  Future<AirmiusJson> shareFile(int fileId, int targetUserId) => _json(
    'POST',
    '/api/v1/uploads/$fileId/share',
    body: {'target_user_id': targetUserId},
  );

  Future<AirmiusJson> createPublicFileShare(int fileId) => _json(
    'POST',
    '/api/v1/uploads/$fileId/public-share',
    body: {'expires_in_days': 7},
  );

  Future<AirmiusJson> revokePublicFileShares(int fileId) =>
      _json('DELETE', '/api/v1/uploads/$fileId/public-share');

  Future<AirmiusJson> notifications({int page = 1, bool unreadOnly = false}) =>
      _json(
        'GET',
        '/api/v1/notifications',
        query: {'page': page.toString(), if (unreadOnly) 'unread_only': '1'},
      );

  Future<AirmiusJson> deliveredNotificationStatus(int actorId, List<int> ids) =>
      _json(
        'GET',
        '/api/v1/notifications',
        query: {
          'actor_id': actorId.toString(),
          for (final (index, id) in ids.indexed)
            'delivered_ids[$index]': id.toString(),
        },
      );

  Future<AirmiusJson> notification(int notificationId) =>
      _json('GET', '/api/v1/notifications/$notificationId');

  Future<AirmiusJson> markNotificationAsRead(int notificationId) =>
      _json('POST', '/api/v1/notifications/$notificationId/read');

  Future<AirmiusJson> markNotificationAsUnread(int notificationId) =>
      _json('POST', '/api/v1/notifications/$notificationId/unread');

  Future<AirmiusJson> markAllNotificationsAsRead() =>
      _json('POST', '/api/v1/notifications/read-all');

  Future<AirmiusJson> deleteNotification(int notificationId) =>
      _json('DELETE', '/api/v1/notifications/$notificationId');

  Future<AirmiusJson> conversations({
    int page = 1,
    int? teamId,
    bool? requests,
    String? inboxFilter,
  }) => _json(
    'GET',
    '/api/v1/chat/conversations',
    query: {
      'page': '$page',
      if (teamId != null) 'team_id': '$teamId',
      if (requests != null) 'requests': requests ? '1' : '0',
      'inbox_filter': ?inboxFilter,
    },
  );

  Future<AirmiusJson> sportMatchings({
    int? matchingId,
    String mode = 'partner',
    int page = 1,
    String? city,
    String? postalCode,
    int? sportId,
    int? radiusKm,
    String? skillLevel,
    double? latitude,
    double? longitude,
  }) => _json(
    'GET',
    '/api/v1/sport-matching',
    query: {
      if (matchingId == null) 'mode': mode,
      if (matchingId != null) 'matching_id': '$matchingId',
      'page': '$page',
      'per_page': '50',
      if (city != null && city.trim().isNotEmpty) 'city': city.trim(),
      if (postalCode != null && postalCode.trim().isNotEmpty)
        'postal_code': postalCode.trim(),
      if (sportId != null) 'sport_id': '$sportId',
      if (latitude != null && longitude != null) ...{
        'latitude': '$latitude',
        'longitude': '$longitude',
        if (radiusKm != null) 'radius_km': '$radiusKm',
      },
      if (skillLevel != null &&
          skillLevel.trim().isNotEmpty &&
          skillLevel != 'all')
        'skill_level': skillLevel.trim(),
    },
  );

  Future<AirmiusJson> createSportMatching(AirmiusJson body) =>
      _json('POST', '/api/v1/sport-matching', body: body);

  Future<AirmiusJson> applyForSportMatching(
    int matchingId, {
    int? teamId,
    int? teamSize,
    String? message,
  }) => _json(
    'POST',
    '/api/v1/sport-matching/$matchingId/apply',
    body: {
      'team_id': ?teamId,
      'team_size': ?teamSize,
      if (message != null && message.trim().isNotEmpty)
        'message': message.trim(),
    },
  );

  Future<AirmiusJson> dismissSportMatching(
    int matchingId, {
    bool dismissed = true,
  }) => _json(
    'POST',
    '/api/v1/sport-matching/$matchingId/dismiss',
    body: {'dismissed': dismissed},
  );

  Future<AirmiusJson> withdrawSportMatching(int matchingId) =>
      _json('POST', '/api/v1/sport-matching/$matchingId/withdraw');

  Future<AirmiusJson> decideSportMatchingApplication(
    int matchingId,
    int applicationId,
    String status,
  ) => _json(
    'PUT',
    '/api/v1/sport-matching/$matchingId/applications/$applicationId',
    body: {'status': status},
  );

  Future<AirmiusJson> updateSportMatchingAttendance(
    int matchingId,
    String action,
  ) => _json(
    'PUT',
    '/api/v1/sport-matching/$matchingId/attendance',
    body: {'action': action},
  );

  Future<AirmiusJson> reportSportMatchingNoShow(
    int matchingId,
    int targetUserId, {
    String? reason,
  }) => _json(
    'POST',
    '/api/v1/sport-matching/$matchingId/attendance/no-show',
    body: {
      'target_user_id': targetUserId,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    },
  );

  Future<AirmiusJson> cancelSportMatching(int matchingId) =>
      _json('POST', '/api/v1/sport-matching/$matchingId/cancel');

  Future<AirmiusJson> challenges({
    String? status,
    String? section,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/challenges',
    query: {
      if (status != null && status.isNotEmpty) 'status': status,
      'section': ?section,
      if (page > 1) 'page': '$page',
    },
  );

  Future<AirmiusJson> challenge(int challengeId, {int? commentId}) =>
      _json('GET', '/api/v1/challenges/$challengeId${commentId == null ? '' : '?comment_id=$commentId'}');

  Future<AirmiusJson> createChallenge(
    AirmiusJson body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/challenges',
    body: body,
    headers: {'Idempotency-Key': ?idempotencyKey},
  );

  Future<AirmiusJson> updateChallenge(int challengeId, AirmiusJson body) =>
      _json('PUT', '/api/v1/challenges/$challengeId', body: body);

  Future<AirmiusJson> deleteChallenge(int challengeId) =>
      _json('DELETE', '/api/v1/challenges/$challengeId');

  Future<AirmiusJson> joinChallenge(int challengeId) =>
      _json('POST', '/api/v1/challenges/$challengeId/join');

  Future<AirmiusJson> respondToChallenge(int challengeId, String status) =>
      _json(
        'PUT',
        '/api/v1/challenges/$challengeId/invitation',
        body: {'status': status},
      );

  Future<AirmiusJson> checkInChallenge(
    int challengeId,
    String date, {
    bool completed = true,
    num? value,
    String? note,
    String slot = 'anytime',
  }) => _json(
    'PUT',
    '/api/v1/challenges/$challengeId/check-ins/$date',
    body: {
      'completed': completed,
      'slot': slot,
      'value': ?value,
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
    },
  );

  Future<AirmiusJson> challengeComments(int challengeId) =>
      _json('GET', '/api/v1/challenges/$challengeId/comments');

  Future<AirmiusJson> addChallengeComment(
    int challengeId,
    String content, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/challenges/$challengeId/comments',
    headers: {'Idempotency-Key': ?idempotencyKey},
    body: {'content': content.trim()},
  );

  Future<AirmiusJson> cancelChallenge(int challengeId) =>
      _json('POST', '/api/v1/challenges/$challengeId/cancel');

  Future<AirmiusJson> createConversation({
    required String type,
    List<int> participantIds = const [],
    int? clubId,
    int? teamId,
    String? name,
    String? description,
    String? message,
    String? scheduledAt,
  }) => _json(
    'POST',
    '/api/v1/chat/conversations',
    body: {
      'type': type,
      if (participantIds.isNotEmpty) 'participant_ids': participantIds,
      'club_id': ?clubId,
      'team_id': ?teamId,
      if (name != null && name.trim().isNotEmpty) 'name': name.trim(),
      if (description != null && description.trim().isNotEmpty)
        'description': description.trim(),
      if (message != null && message.trim().isNotEmpty)
        'message': message.trim(),
      if (scheduledAt != null && scheduledAt.trim().isNotEmpty)
        'scheduled_at': scheduledAt.trim(),
    },
  );

  Future<AirmiusJson> conversation(int conversationId) =>
      _json('GET', '/api/v1/chat/conversations/$conversationId');

  Future<AirmiusJson> message(int messageId) =>
      _json('GET', '/api/v1/chat/messages/$messageId');

  Future<AirmiusJson> conversationMessages(
    int conversationId, {
    int page = 1,
    int? afterId,
  }) => _json(
    'GET',
    '/api/v1/chat/conversations/$conversationId/messages',
    query: {'page': '$page', if (afterId != null) 'after_id': '$afterId'},
  );

  Future<AirmiusJson> sendConversationMessage(
    int conversationId,
    String message, {
    String? clientId,
  }) => _json(
    'POST',
    '/api/v1/chat/conversations/$conversationId/messages',
    body: {'message': message, 'client_id': ?clientId},
  );

  Future<AirmiusJson> sendScheduledMessageNow(int messageId) =>
      _json('POST', '/api/v1/chat/messages/$messageId/send-now');

  Future<AirmiusJson> markConversationRead(
    int conversationId, {
    required int throughMessageId,
  }) => _json(
    'POST',
    '/api/v1/chat/conversations/$conversationId/read',
    body: {'through_message_id': throughMessageId},
  );

  Future<AirmiusJson> sendConversationTyping(int conversationId, bool typing) =>
      _json(
        'POST',
        '/api/v1/chat/conversations/$conversationId/typing',
        body: {'typing': typing},
      );

  Future<AirmiusJson> updateConversation(
    int conversationId,
    AirmiusJson payload,
  ) =>
      _json('PUT', '/api/v1/chat/conversations/$conversationId', body: payload);

  Future<AirmiusJson> muteConversation(int conversationId, int minutes) =>
      _json(
        'PUT',
        '/api/v1/chat/conversations/$conversationId/mute',
        body: {'minutes': minutes},
      );

  Future<AirmiusJson> leaveConversation(int conversationId) =>
      _json('DELETE', '/api/v1/chat/conversations/$conversationId/leave');

  Future<AirmiusJson> clearConversation(int conversationId) =>
      _json('DELETE', '/api/v1/chat/conversations/$conversationId/clear');

  Future<AirmiusJson> deleteConversationForMe(int conversationId) => _json(
    'DELETE',
    '/api/v1/chat/conversations/$conversationId/delete-for-me',
  );

  Future<AirmiusJson> inviteConversationMembers(
    int conversationId,
    List<int> participantIds,
  ) => _json(
    'POST',
    '/api/v1/chat/conversations/$conversationId/members',
    body: {'participant_ids': participantIds},
  );

  Future<AirmiusJson> removeConversationMember(
    int conversationId,
    int userId,
  ) => _json(
    'DELETE',
    '/api/v1/chat/conversations/$conversationId/members/$userId',
  );

  Future<AirmiusJson> transferConversationOwner(
    int conversationId,
    int userId,
  ) => _json(
    'PUT',
    '/api/v1/chat/conversations/$conversationId/owner',
    body: {'user_id': userId},
  );

  Future<AirmiusJson> updateConversationMemberRole(
    int conversationId,
    int userId,
    String role,
  ) => _json(
    'PUT',
    '/api/v1/chat/conversations/$conversationId/members/$userId/role',
    body: {'role': role},
  );

  Future<AirmiusJson> deleteConversation(int conversationId) =>
      _json('DELETE', '/api/v1/chat/conversations/$conversationId');

  Future<AirmiusJson> acceptConversationInvitation(int invitationId) => _json(
    'POST',
    '/api/v1/chat/conversation-invitations/$invitationId/accept',
  );

  Future<AirmiusJson> respondToMessageRequest(
    int conversationId,
    String decision,
  ) => _json(
    'POST',
    '/api/v1/chat/conversations/$conversationId/request',
    body: {'decision': decision},
  );

  Future<AirmiusJson> conversationInvitations() =>
      _json('GET', '/api/v1/chat/conversation-invitations');

  Future<AirmiusJson> declineConversationInvitation(int invitationId) => _json(
    'POST',
    '/api/v1/chat/conversation-invitations/$invitationId/decline',
  );

  Future<AirmiusJson> reactToMessage(int messageId, String reaction) => _json(
    'POST',
    '/api/v1/chat/messages/$messageId/reactions',
    body: {'reaction': reaction},
  );

  Future<AirmiusJson> hideMessage(int messageId) =>
      _json('DELETE', '/api/v1/chat/messages/$messageId/hide');

  Future<AirmiusJson> deleteMessage(int messageId, {bool scheduledOnly = false}) =>
      _json(
        'DELETE',
        '/api/v1/chat/messages/$messageId',
        query: scheduledOnly ? const {'scheduled_only': '1'} : const {},
      );

  Future<AirmiusJson> feed({int page = 1, int perPage = 20}) => _json(
    'GET',
    '/api/v1/feed',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> profilePosts(
    int userId, {
    int page = 1,
    int perPage = 8,
  }) => _json(
    'GET',
    '/api/v1/users/$userId/posts',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> feedPost(int postId) =>
      _json('GET', '/api/v1/posts/$postId');

  Future<AirmiusJson> createFeedPost(AirmiusJson payload) =>
      _json('POST', '/api/v1/feed', body: payload);

  Future<AirmiusJson> togglePostLike(int postId) =>
      _json('POST', '/api/v1/posts/$postId/like', body: {'reaction': 'like'});

  Future<AirmiusJson> togglePostHelpful(int postId) => _json(
    'POST',
    '/api/v1/posts/$postId/helpful',
    body: {'reaction': 'helpful'},
  );

  Future<AirmiusJson> updatePost(int postId, AirmiusJson body) =>
      _json('PUT', '/api/v1/posts/$postId', body: body);

  Future<AirmiusJson> deletePost(int postId) async {
    try {
      return await _deletePostRequest(
        'POST',
        '/api/v1/posts/$postId',
        body: {'_method': 'DELETE'},
      );
    } on AirmiusApiException catch (error) {
      if (!_canTryPostDeleteFallback(error.statusCode)) {
        rethrow;
      }
    }

    try {
      return await _deletePostRequest('POST', '/api/v1/posts/$postId/delete');
    } on AirmiusApiException catch (error) {
      if (!_canTryPostDeleteFallback(error.statusCode)) {
        rethrow;
      }
    }

    try {
      return await _deletePostRequest('DELETE', '/api/v1/posts/$postId');
    } on AirmiusApiException catch (error) {
      if (error.statusCode == 404 || error.statusCode == 599) {
        return {'deleted': true};
      }
      rethrow;
    }
  }

  Future<AirmiusJson> _deletePostRequest(
    String method,
    String path, {
    AirmiusJson? body,
  }) async {
    final response = await transport.send(
      AirmiusApiRequest(
        method: method,
        path: path,
        body: body,
        headers: _headers,
      ),
    );

    if (response.statusCode >= 200 && response.statusCode < 400) {
      final trimmed = response.body.trim();
      if (trimmed.isEmpty) return {'deleted': true};

      try {
        return response.json;
      } catch (_) {
        return {'deleted': true};
      }
    }

    throw AirmiusApiException(
      statusCode: response.statusCode,
      body: response.body,
      path: path,
    );
  }

  bool _canTryPostDeleteFallback(int statusCode) {
    return statusCode == 404 ||
        statusCode == 405 ||
        statusCode == 419 ||
        statusCode == 599;
  }

  Future<AirmiusJson> reportContent({
    required String type,
    required int id,
    String reason = 'other',
    String? details,
  }) {
    return _json(
      'POST',
      '/api/v1/reports',
      body: {
        'type': type,
        'id': id,
        'reason': reason,
        if (details != null && details.trim().isNotEmpty)
          'details': details.trim(),
      },
    );
  }

  Future<AirmiusJson> postComments(
    int postId, {
    int page = 1,
    int perPage = 20,
  }) => _json(
    'GET',
    '/api/v1/posts/$postId/comments',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> createPostComment(int postId, String content) => _json(
    'POST',
    '/api/v1/posts/$postId/comments',
    body: {'content': content},
  );

  Future<AirmiusJson> updateComment(int commentId, String content) =>
      _json('PUT', '/api/v1/comments/$commentId', body: {'content': content});

  Future<AirmiusJson> deleteComment(int commentId) =>
      _json('DELETE', '/api/v1/comments/$commentId');

  Future<AirmiusJson> stories({int limit = 30}) =>
      _json('GET', '/api/v1/stories', query: {'limit': '$limit'});

  Future<AirmiusJson> markStoryViewed(int storyId) =>
      _json('POST', '/api/v1/stories/$storyId/viewed');

  Future<AirmiusJson> reactToStory(int storyId, String reaction) => _json(
    'POST',
    '/api/v1/stories/$storyId/react',
    body: {'reaction': reaction},
  );

  Future<AirmiusJson> deleteStory(int storyId) =>
      _json('DELETE', '/api/v1/stories/$storyId');

  /// Returns the authenticated user's live dashboard flow.  The endpoint
  /// intentionally contains only resources visible to that user (training,
  /// events, nutrition and notifications), so the home screen never has to
  /// invent placeholder metrics.
  Future<AirmiusJson> dashboardDailyFlow() =>
      _json('GET', '/api/v1/dashboard/daily-flow');

  Future<AirmiusJson> events({
    int page = 1,
    DateTime? from,
    DateTime? to,
    String? search,
    String? type,
    String? visibility,
    int? clubId,
    int? teamId,
    String? period,
    String? calendarMonth,
  }) => _json(
    'GET',
    '/api/v1/events',
    query: {
      'page': '$page',
      if (from != null) 'from': from.toIso8601String(),
      if (to != null) 'to': to.toIso8601String(),
      if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      if (type != null && type.isNotEmpty) 'type': type,
      if (visibility != null && visibility.isNotEmpty) 'visibility': visibility,
      if (clubId != null) 'club_id': '$clubId',
      if (teamId != null) 'team_id': '$teamId',
      if (period != null && period.isNotEmpty) 'period': period,
      if (calendarMonth != null && calendarMonth.isNotEmpty)
        'calendar_month': calendarMonth,
    },
  );

  Future<AirmiusJson> createEvent(AirmiusJson body) =>
      _json('POST', '/api/v1/events', body: body);

  Future<AirmiusJson> event(int eventId) =>
      _json('GET', '/api/v1/events/$eventId');

  Future<AirmiusJson> eventComments(int eventId, {int page = 1}) => _json(
    'GET',
    '/api/v1/events/$eventId/comments',
    query: {'page': '$page'},
  );

  Future<AirmiusJson> createEventComment(int eventId, String content) => _json(
    'POST',
    '/api/v1/events/$eventId/comments',
    body: {'content': content},
  );

  Future<AirmiusJson> updateEvent(int eventId, AirmiusJson body) =>
      _json('PUT', '/api/v1/events/$eventId', body: body);

  Future<AirmiusJson> cancelEvent(int eventId, {String? reason}) => _json(
    'POST',
    '/api/v1/events/$eventId/cancel',
    body: {
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    },
  );

  Future<AirmiusJson> deleteEvent(int eventId) =>
      _json('DELETE', '/api/v1/events/$eventId');

  Future<AirmiusJson> eventAttendance(int eventId) =>
      _json('GET', '/api/v1/events/$eventId/attendance');

  Future<AirmiusJson> eventAttendanceCorrections(int eventId) =>
      _json('GET', '/api/v1/events/$eventId/attendance/corrections');

  Future<AirmiusJson> recordEventAttendance(
    int eventId,
    List<AirmiusJson> attendance,
  ) => _json(
    'PUT',
    '/api/v1/events/$eventId/attendance',
    body: {'attendance': attendance},
  );

  Future<AirmiusJson> finalizeEventAttendance(int eventId) =>
      _json('POST', '/api/v1/events/$eventId/attendance/finalize');

  Future<AirmiusJson> issueEventCheckInToken(
    int eventId, {
    required int userId,
    String? deviceId,
    int ttlSeconds = 180,
  }) => _json(
    'POST',
    '/api/v1/events/$eventId/check-in-tokens',
    body: {
      'user_id': userId,
      'ttl_seconds': ttlSeconds,
      if (deviceId != null && deviceId.trim().isNotEmpty)
        'device_id': deviceId.trim(),
    },
  );

  Future<AirmiusJson> checkInEvent(
    int eventId, {
    required String token,
    String? deviceId,
  }) => _json(
    'POST',
    '/api/v1/events/$eventId/check-in',
    body: {
      'token': token,
      if (deviceId != null && deviceId.trim().isNotEmpty)
        'device_id': deviceId.trim(),
    },
  );

  Future<AirmiusJson> respondToEvent(
    int eventId,
    String status, {
    String? reason,
  }) => _json(
    'POST',
    '/api/v1/events/$eventId/participation',
    body: {'status': status, 'response_reason': ?reason},
  );

  Future<AirmiusJson> leaveEvent(int eventId) =>
      _json('DELETE', '/api/v1/events/$eventId/participation');

  Future<AirmiusJson> eventDecisions(int eventId) =>
      _json('GET', '/api/v1/events/$eventId/decisions');

  Future<AirmiusJson> createEventDecision(int eventId, AirmiusJson body) =>
      _json('POST', '/api/v1/events/$eventId/decisions', body: body);

  Future<AirmiusJson> castEventDecisionVote(
    int eventId,
    int decisionId,
    int optionId,
  ) => _json(
    'POST',
    '/api/v1/events/$eventId/decisions/$decisionId/vote',
    body: {'option_id': optionId},
  );

  Future<AirmiusJson> closeEventDecision(int eventId, int decisionId) =>
      _json('POST', '/api/v1/events/$eventId/decisions/$decisionId/close');

  Future<AirmiusJson> trainerCockpit({
    String period = 'week',
    Map<String, String> filters = const {},
  }) => _json(
    'GET',
    '/api/v1/trainer-cockpit',
    query: {...filters, 'period': period},
  );

  Future<AirmiusJson> trainingPlanEvaluation(Map<String, String> filters) =>
      _json('GET', '/api/v1/trainer-cockpit/plan-evaluation', query: filters);

  Future<AirmiusJson> replyToPlanEvaluation(int logId, String body) => _json(
    'POST',
    '/api/v1/trainer-cockpit/plan-evaluation/logs/$logId/feedback',
    body: {'body': body},
  );

  Future<AirmiusJson> sendTrainerFeedback(int logId, String body) => _json(
    'POST',
    '/api/v1/training/logs/$logId/feedback',
    body: {'body': body.trim()},
  );

  Future<AirmiusJson> trainingAvailability({int? userId}) => _json(
    'GET',
    '/api/v1/training/availability',
    query: {if (userId != null) 'user_id': '$userId'},
  );

  Future<AirmiusJson> createTrainingAvailability(AirmiusJson body) =>
      _json('POST', '/api/v1/training/availability', body: body);

  Future<AirmiusJson> updateTrainingAvailability(
    int statusId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/training/availability/$statusId', body: body);

  Future<AirmiusJson> clearTrainingAvailability(int statusId) =>
      _json('DELETE', '/api/v1/training/availability/$statusId');

  Future<AirmiusJson> trainingPlans({
    int page = 1,
    int perPage = 30,
    bool includeItems = true,
  }) => _json(
    'GET',
    '/api/v1/training/plans',
    query: {
      'page': '$page',
      'per_page': '$perPage',
      if (includeItems) 'include_items': '1',
    },
  );

  Future<AirmiusJson> trainingRouteOptions() =>
      _json('GET', '/api/v1/training/route-options');

  Future<AirmiusJson> trainingTemplates({int page = 1, int perPage = 30}) =>
      _json(
        'GET',
        '/api/v1/training/templates',
        query: {'page': '$page', 'per_page': '$perPage'},
      );

  Future<AirmiusJson> trainingPlan(int planId) =>
      _json('GET', '/api/v1/training/plans/$planId');

  Future<AirmiusJson> createTrainingPlan(AirmiusJson body) =>
      _json('POST', '/api/v1/training/plans', body: body);

  Future<AirmiusJson> updateTrainingPlan(int planId, AirmiusJson body) =>
      _json('PUT', '/api/v1/training/plans/$planId', body: body);

  Future<AirmiusJson> deleteTrainingPlan(int planId) =>
      _json('DELETE', '/api/v1/training/plans/$planId');

  Future<AirmiusJson> publishTrainingPlan(int planId) =>
      _json('POST', '/api/v1/training/plans/$planId/publish');

  Future<AirmiusJson> duplicateTrainingPlan(int planId) =>
      _json('POST', '/api/v1/training/plans/$planId/duplicate');

  Future<AirmiusJson> createTrainingTemplate(int planId, {String? title}) =>
      _json(
        'POST',
        '/api/v1/training/plans/$planId/template',
        body: {
          if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
        },
      );

  Future<AirmiusJson> instantiateTrainingTemplate(
    int templateId, {
    String? title,
    String? startsOn,
    String? endsOn,
  }) => _json(
    'POST',
    '/api/v1/training/templates/$templateId/instantiate',
    body: {
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      if (startsOn != null && startsOn.trim().isNotEmpty)
        'starts_on': startsOn.trim(),
      if (endsOn != null && endsOn.trim().isNotEmpty) 'ends_on': endsOn.trim(),
    },
  );

  Future<AirmiusJson> createTrainingPlanItem(int planId, AirmiusJson body) =>
      _json('POST', '/api/v1/training/plans/$planId/items', body: body);

  Future<AirmiusJson> updateTrainingPlanItem(
    int planId,
    int itemId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/training/plans/$planId/items/$itemId', body: body);

  Future<AirmiusJson> deleteTrainingPlanItem(int planId, int itemId) =>
      _json('DELETE', '/api/v1/training/plans/$planId/items/$itemId');

  Future<AirmiusJson> duplicateTrainingPlanItem(int planId, int itemId) =>
      _json('POST', '/api/v1/training/plans/$planId/items/$itemId/duplicate');

  Future<AirmiusJson> markTrainingPlanItemMissed(
    int planId,
    int itemId, {
    required String reason,
    required bool notifyTrainer,
    String? notes,
    int? userId,
  }) => _json(
    'POST',
    '/api/v1/training/plans/$planId/items/$itemId/missed',
    body: {
      'reason': reason,
      'notify_trainer': notifyTrainer,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      'user_id': ?userId,
    },
  );

  Future<AirmiusJson> previewAiTrainingPlan(AirmiusJson body) =>
      _json('POST', '/api/v1/training/ai/plans/preview', body: body);

  Future<AirmiusJson> aiTrainingGeneration([String id = 'latest']) =>
      _json('GET', '/api/v1/training/ai/generations/$id');

  Future<AirmiusJson> saveAiTrainingPlan(AirmiusJson body) =>
      _json('POST', '/api/v1/training/ai/plans', body: body);

  Future<AirmiusJson> trainingLogs({
    int page = 1,
    int perPage = 30,
    int? trainingPlanId,
    String? status,
  }) => _json(
    'GET',
    '/api/v1/training/logs',
    query: {
      'page': '$page',
      'per_page': '$perPage',
      if (trainingPlanId != null) 'training_plan_id': '$trainingPlanId',
      if (status != null && status.trim().isNotEmpty) 'status': status.trim(),
    },
  );

  Future<AirmiusJson> trainingLog(int logId) =>
      _json('GET', '/api/v1/training/logs/$logId');

  Future<AirmiusJson> createTrainingLog(
    AirmiusJson body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/training/logs',
    body: body,
    headers: {'Idempotency-Key': ?idempotencyKey},
  );

  Future<AirmiusJson> updateTrainingLog(int logId, AirmiusJson body) =>
      _json('PUT', '/api/v1/training/logs/$logId', body: body);

  Future<AirmiusJson> deleteTrainingLog(int logId) =>
      _json('DELETE', '/api/v1/training/logs/$logId');

  Future<AirmiusJson> trainingAnalytics({int? userId, int days = 28}) => _json(
    'GET',
    '/api/v1/training/analytics',
    query: {'days': '$days', if (userId != null) 'user_id': '$userId'},
  );

  Future<AirmiusJson> trainingExercises({
    String? query,
    String? sportType,
    String? category,
  }) => _json(
    'GET',
    '/api/v1/training/exercises',
    query: {
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (sportType != null && sportType.trim().isNotEmpty)
        'sport_type': sportType.trim(),
      if (category != null && category.isNotEmpty) 'category': category,
    },
  );

  Future<AirmiusJson> trainingExercise(int exerciseId) =>
      _json('GET', '/api/v1/training/exercises/$exerciseId');

  Future<AirmiusJson> createTrainingExercise(AirmiusJson body) =>
      _json('POST', '/api/v1/training/exercises', body: body);

  Future<AirmiusJson> updateTrainingExercise(
    int exerciseId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/training/exercises/$exerciseId', body: body);

  Future<AirmiusJson> deleteTrainingExercise(int exerciseId) =>
      _json('DELETE', '/api/v1/training/exercises/$exerciseId');

  Future<AirmiusJson> addTrainingExerciseToPlan(
    int exerciseId,
    int trainingPlanId,
  ) => _json(
    'POST',
    '/api/v1/training/exercises/$exerciseId/add-to-plan',
    body: {'training_plan_id': trainingPlanId},
  );

  Future<AirmiusJson> nutrition({String? date}) =>
      _json('GET', '/api/v1/nutrition', query: {'date': ?date});

  Future<AirmiusJson> updateNutritionGoal(AirmiusJson body) =>
      _json('PATCH', '/api/v1/nutrition/goal', body: body);

  Future<AirmiusJson> searchNutritionFoods(String query) =>
      _json('GET', '/api/v1/nutrition/foods/search', query: {'q': query});

  Future<AirmiusJson> lookupNutritionBarcode(String barcode) => _json(
    'GET',
    '/api/v1/nutrition/foods/barcode',
    query: {'barcode': barcode},
  );

  Future<AirmiusJson> createNutritionMeal(AirmiusJson body) =>
      _json('POST', '/api/v1/nutrition/meals', body: body);

  Future<AirmiusJson> updateNutritionMeal(int mealId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/nutrition/meals/$mealId', body: body);

  Future<AirmiusJson> deleteNutritionMeal(int mealId) =>
      _json('DELETE', '/api/v1/nutrition/meals/$mealId');

  Future<AirmiusJson> logNutritionWater({
    required String date,
    required int amountMl,
    String? title,
    String? submissionId,
  }) => _json(
    'POST',
    '/api/v1/nutrition/water',
    body: {
      'eaten_on': date,
      'amount_ml': amountMl,
      'submission_id': ?submissionId,
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
    },
  );

  Future<AirmiusJson> sportRoutes({int page = 1, int perPage = 50}) => _json(
    'GET',
    '/api/v1/sport-routes',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> sportRoute(int routeId) =>
      _json('GET', '/api/v1/sport-routes/$routeId');

  Future<AirmiusJson> createSportRoute(AirmiusJson body) =>
      _json('POST', '/api/v1/sport-routes', body: body);

  Future<AirmiusJson> updateSportRoute(int routeId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/sport-routes/$routeId', body: body);

  Future<AirmiusJson> duplicateSportRoute(int routeId) =>
      _json('POST', '/api/v1/sport-routes/$routeId/duplicate');

  Future<AirmiusJson> generateSportRouteProposal(AirmiusJson body) =>
      _json('POST', '/api/v1/sport-route-proposals', body: body);

  Future<AirmiusJson> deleteSportRoute(int routeId) =>
      _json('DELETE', '/api/v1/sport-routes/$routeId');

  Future<AirmiusJson> sportTracks({int page = 1, int perPage = 50}) => _json(
    'GET',
    '/api/v1/sport-tracks',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> createSportTrack(AirmiusJson body) =>
      _json('POST', '/api/v1/sport-tracks', body: body);

  Future<AirmiusJson> updateSportTrack(int trackId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/sport-tracks/$trackId', body: body);

  Future<AirmiusJson> appendSportTrackPoints(
    int trackId,
    List<AirmiusJson> points,
  ) => _json(
    'POST',
    '/api/v1/sport-tracks/$trackId/points',
    body: {'track_points': points},
  );

  Future<AirmiusJson> completeSportTrack(
    int trackId, {
    int? activeDurationSeconds,
  }) => _json(
    'POST',
    '/api/v1/sport-tracks/$trackId/complete',
    body: {'active_duration_seconds': ?activeDurationSeconds},
  );

  Future<AirmiusJson> deleteSportTrack(int trackId) =>
      _json('DELETE', '/api/v1/sport-tracks/$trackId');

  Future<AirmiusJson> sportPlaces({int page = 1, int perPage = 50}) => _json(
    'GET',
    '/api/v1/sport-places',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> sportPlace(int placeId) =>
      _json('GET', '/api/v1/sport-places/$placeId');

  Future<AirmiusJson> sportProfiles() => _json('GET', '/api/v1/sport-profiles');

  Future<AirmiusJson> sportCv() => _json('GET', '/api/v1/users/me/sport-cv');

  Future<AirmiusJson> sportCvForUser(int userId) =>
      _json('GET', '/api/v1/users/$userId/sport-cv');

  Future<AirmiusJson> profileFeedback(int userId, {int page = 1}) => _json(
    'GET',
    '/api/v1/users/$userId/profile-feedback',
    query: {'page': '$page'},
  );

  Future<AirmiusJson> recommendProfile(
    int userId, {
    required String relationship,
    required String body,
    required String idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/users/$userId/recommendations',
    body: {'relationship': relationship, 'body': body.trim()},
    headers: {'Idempotency-Key': idempotencyKey},
  );

  Future<AirmiusJson> endorseProfileSkill(
    int userId,
    int skillId, {
    required String relationship,
    required String level,
    required String comment,
  }) => _json(
    'POST',
    '/api/v1/users/$userId/skills/$skillId/endorse',
    body: {
      'relationship': relationship,
      'level': level,
      'comment': comment.trim(),
    },
  );

  Future<AirmiusJson> decideProfileRecommendation(
    int recommendationId, {
    required bool approve,
  }) {
    return _json(
      'PUT',
      approve
          ? '/api/v1/profile/recommendations/$recommendationId/approve'
          : '/api/v1/profile/recommendations/$recommendationId/reject',
    );
  }

  Future<AirmiusJson> followUser(int userId) =>
      _json('POST', '/api/v1/users/$userId/follow');

  Future<AirmiusJson> unfollowUser(int userId) =>
      _json('DELETE', '/api/v1/users/$userId/follow');

  Future<AirmiusJson> blockUser(int userId) =>
      _json('POST', '/api/v1/users/$userId/block');

  Future<AirmiusJson> unblockUser(int userId) =>
      _json('DELETE', '/api/v1/users/$userId/block');

  Future<AirmiusJson> updateSportProfile(int sportId, AirmiusJson body) =>
      _json('PUT', '/api/v1/sport-profiles/$sportId', body: body);

  Future<AirmiusJson> deleteSportProfile(int sportId) =>
      _json('DELETE', '/api/v1/sport-profiles/$sportId');

  Future<AirmiusJson> updateSportSkill(int skillId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/sport-skills/$skillId', body: body);

  Future<AirmiusJson> createSportPlace(AirmiusJson body) =>
      _json('POST', '/api/v1/sport-places', body: body);

  Future<AirmiusJson> updateSportPlace(int placeId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/sport-places/$placeId', body: body);

  Future<AirmiusJson> deleteSportPlace(int placeId) =>
      _json('DELETE', '/api/v1/sport-places/$placeId');

  Future<AirmiusJson> friends() => _json('GET', '/api/v1/friends');

  Future<AirmiusJson> chatContactChoices({
    required int page,
    String search = '',
    int? conversationId,
  }) => _json(
    'GET',
    '/api/v1/friends',
    query: {
      'choices': 'chat',
      'page': '$page',
      if (search.isNotEmpty) 'q': search,
      if (conversationId != null) 'conversation_id': '$conversationId',
    },
  );

  /// Returns the authenticated user's maturity and onboarding overview.
  ///
  /// The endpoint is intentionally read-only and scoped server-side to the
  /// current account; no profile or moderation data is accepted from the
  /// client.
  Future<AirmiusJson> maturityOverview() =>
      _json('GET', '/api/v1/maturity/overview');

  Future<AirmiusJson> badges({int page = 1, int perPage = 50}) => _json(
    'GET',
    '/api/v1/badges',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> badge(int awardId) =>
      _json('GET', '/api/v1/badges/$awardId');

  Future<AirmiusJson> learning({
    String? query,
    String? category,
    String? level,
    String? price,
    String? language,
  }) => _json(
    'GET',
    '/api/v1/learning',
    query: {
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (category != null && category.trim().isNotEmpty)
        'category': category.trim(),
      if (level != null && level.trim().isNotEmpty) 'level': level.trim(),
      if (price != null && price.trim().isNotEmpty) 'price': price.trim(),
      if (language != null && language.isNotEmpty) 'language': language,
    },
  );

  Future<AirmiusJson> learningCourse(int courseId) =>
      _json('GET', '/api/v1/learning/courses/$courseId');

  Future<AirmiusJson> enrollLearningCourse(int courseId) =>
      _json('POST', '/api/v1/learning/courses/$courseId/enroll');

  Future<AirmiusJson> updateLearningParticipation(
    int enrollmentId,
    String action,
  ) => _json(
    'PUT',
    '/api/v1/learning/enrollments/$enrollmentId/participation',
    body: {'action': action},
  );

  Future<AirmiusJson> completeLearningLesson(int courseId, int lessonId) =>
      _json(
        'PUT',
        '/api/v1/learning/courses/$courseId/lessons/$lessonId/complete',
      );

  Future<AirmiusJson> trackLearningLesson(
    int courseId,
    int lessonId,
    int watchSeconds,
  ) => _json(
    'PUT',
    '/api/v1/learning/courses/$courseId/lessons/$lessonId/progress',
    body: {'watch_seconds': watchSeconds},
  );

  Future<AirmiusJson> addLearningNote(
    int courseId,
    int lessonId,
    String body,
  ) => _json(
    'POST',
    '/api/v1/learning/courses/$courseId/lessons/$lessonId/notes',
    body: {'body': body},
  );

  Future<AirmiusJson> addLearningComment(
    int courseId,
    int lessonId,
    String body,
  ) => _json(
    'POST',
    '/api/v1/learning/courses/$courseId/lessons/$lessonId/comments',
    body: {'body': body},
  );

  Future<AirmiusJson> submitLearningQuiz(
    int courseId,
    int quizId,
    AirmiusJson answers, {
    int? revision,
  }) => _json(
    'POST',
    '/api/v1/learning/courses/$courseId/quizzes/$quizId/attempts',
    body: {'answers': answers, 'quiz_revision': ?revision},
  );

  Future<AirmiusJson> submitLearningAssignment(
    int courseId,
    int assignmentId, {
    String? body,
    String? attachmentUrl,
    AirmiusJson? answers,
    int? revision,
  }) => _json(
    'POST',
    '/api/v1/learning/courses/$courseId/assignments/$assignmentId/submissions',
    body: {
      'answers': ?answers,
      'assignment_revision': ?revision,
      if (body != null && body.trim().isNotEmpty) 'body': body.trim(),
      if (attachmentUrl != null && attachmentUrl.trim().isNotEmpty)
        'attachment_url': attachmentUrl.trim(),
    },
  );

  Future<AirmiusJson> reviewLearningCourse(
    int courseId, {
    required int rating,
    String? body,
  }) => _json(
    'POST',
    '/api/v1/learning/courses/$courseId/reviews',
    body: {
      'rating': rating,
      if (body != null && body.trim().isNotEmpty) 'body': body.trim(),
    },
  );

  Future<AirmiusJson> learningCertificate(int certificateId) =>
      _json('GET', '/api/v1/learning/certificates/$certificateId');

  Future<AirmiusJson> creatorApplications({
    bool review = false,
    int page = 1,
    int? applicationId,
  }) => _json(
    'GET',
    '/api/v1/learning/creator-applications?review=${review ? 1 : 0}&page=$page${applicationId == null ? '' : '&application=$applicationId'}',
  );

  Future<AirmiusJson> submitCreatorApplication(AirmiusJson body) =>
      _json('POST', '/api/v1/learning/creator-applications', body: body);

  Future<AirmiusJson> replyCreatorApplication(int id, AirmiusJson body) =>
      _json(
        'POST',
        '/api/v1/learning/creator-applications/$id/reply',
        body: body,
      );

  Future<AirmiusJson> learningStudio({int? courseId}) => _json(
    'GET',
    '/api/v1/learning-studio',
    query: {if (courseId != null) 'course': '$courseId'},
  );

  Future<AirmiusJson> learningQualityCourses({
    String query = '',
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/admin/learning/courses',
    query: {'q': query, 'page': '$page'},
  );

  Future<AirmiusJson> updateLearningCourseQuality(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/admin/learning/courses/$courseId/quality',
    body: body,
  );

  Future<AirmiusJson> createLearningStudioCourse(AirmiusJson body) =>
      _json('POST', '/api/v1/learning-studio/courses', body: body);

  Future<AirmiusJson> updateLearningStudioCourse(
    int courseId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/learning-studio/courses/$courseId', body: body);

  Future<AirmiusJson> createLearningStudioSection(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/sections',
    body: body,
  );

  Future<AirmiusJson> deleteLearningStudioCourse(int courseId) => _json(
    'DELETE',
    '/api/v1/learning-studio/courses/$courseId',
    body: {'confirmation': 'DELETE'},
  );

  Future<AirmiusJson> deleteLearningStudioSection(
    int courseId,
    int sectionId,
  ) => _json(
    'DELETE',
    '/api/v1/learning-studio/courses/$courseId/sections/$sectionId',
    body: {'confirmation': 'DELETE'},
  );

  Future<AirmiusJson> createLearningStudioLesson(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/lessons',
    body: body,
  );

  Future<AirmiusJson> updateLearningStudioLesson(
    int courseId,
    int lessonId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/lessons/$lessonId',
    body: body,
  );

  Future<AirmiusJson> deleteLearningStudioLesson(int courseId, int lessonId) =>
      _json(
        'DELETE',
        '/api/v1/learning-studio/courses/$courseId/lessons/$lessonId',
      );

  Future<AirmiusJson> reorderLearningStudioLessons(
    int courseId,
    List<AirmiusJson> lessons,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/lessons/reorder',
    body: {'lessons': lessons},
  );

  Future<AirmiusJson> updateLearningStudioQuestion(
    int courseId,
    int commentId,
    String status,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/comments/$commentId',
    body: {'status': status},
  );

  Future<AirmiusJson> replyLearningStudioQuestion(
    int courseId,
    int commentId,
    String body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/comments/$commentId/replies',
    body: {'body': body.trim()},
  );

  Future<AirmiusJson> updateLearningStudioQuiz(
    int courseId,
    int quizId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/quizzes/$quizId',
    body: body,
  );
  Future<AirmiusJson> gradeLearningStudioQuiz(
    int courseId,
    int quizId,
    int attemptId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/quizzes/$quizId/attempts/$attemptId',
    body: body,
  );
  Future<AirmiusJson> updateLearningStudioAssignment(
    int courseId,
    int assignmentId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/assignments/$assignmentId',
    body: body,
  );

  Future<AirmiusJson> createLearningStudioQuiz(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/quizzes',
    body: body,
  );

  Future<AirmiusJson> deleteLearningStudioQuiz(int courseId, int quizId) =>
      _json(
        'DELETE',
        '/api/v1/learning-studio/courses/$courseId/quizzes/$quizId',
      );

  Future<AirmiusJson> createLearningStudioAssignment(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/assignments',
    body: body,
  );

  Future<AirmiusJson> gradeLearningStudioAssignment(
    int courseId,
    int submissionId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/assignment-submissions/$submissionId',
    body: body,
  );

  Future<AirmiusJson> createLearningStudioCoupon(
    int courseId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/coupons',
    body: body,
  );

  Future<AirmiusJson> grantLearningStudioEnrollment(
    int courseId,
    String email,
  ) => _json(
    'POST',
    '/api/v1/learning-studio/courses/$courseId/enrollments',
    body: {'email': email.trim()},
  );

  Future<AirmiusJson> revokeLearningStudioEnrollment(
    int courseId,
    int enrollmentId,
  ) => _json(
    'PUT',
    '/api/v1/learning-studio/courses/$courseId/enrollments/$enrollmentId/revoke',
  );

  Future<AirmiusJson> publicBlog({
    String? query,
    String? category,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/public/blog',
    query: {
      'page': '$page',
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (category != null && category.trim().isNotEmpty)
        'category': category.trim(),
    },
  );

  Future<AirmiusJson> publicBlogPost(String slug) =>
      _json('GET', '/api/v1/public/blog/${Uri.encodeComponent(slug)}');

  Future<AirmiusJson> publicSponsors() =>
      _json('GET', '/api/v1/public/sponsors');

  Future<AirmiusJson> publicActiveAd({
    String placement = 'feed',
    String? device,
    List<int> excludePosts = const [],
    String? feedSession,
  }) => _json(
    'GET',
    token == null ? '/api/v1/public/ads/active' : '/api/v1/ads/active',
    query: {
      'placement': placement,
      if (excludePosts.isNotEmpty) 'exclude_posts': excludePosts.join(','),
      if (token != null) 'defer_impression': '1',
      'feed_session': ?feedSession,
    },
    headers: {'X-Airmius-Ad-Device': ?device},
  );

  Future<AirmiusJson> confirmAdImpression(String deliveryToken) =>
      _json('POST', '/api/v1/ads/impression', body: {'token': deliveryToken});

  Future<AirmiusJson> clickDeliveredAd(String deliveryToken) =>
      _json('POST', '/api/v1/ads/click', body: {'token': deliveryToken});

  Future<AirmiusJson> publicRecruitingJobs({
    int? clubId,
    String? query,
    String? type,
    String? sportType,
    String? address,
    String? sort,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/public/recruiting/jobs',
    query: {
      if (clubId != null) 'club_id': '$clubId',
      'page': '$page',
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (type != null && type.trim().isNotEmpty) 'type': type.trim(),
      if (sportType != null && sportType.trim().isNotEmpty)
        'sport_type': sportType.trim(),
      if (address != null && address.trim().isNotEmpty)
        'address': address.trim(),
      if (sort != null && sort.trim().isNotEmpty) 'sort': sort.trim(),
    },
  );

  Future<AirmiusJson> withdrawRecruitingInterest(int applicationId) => _json(
    'DELETE',
    '/api/v1/public/recruiting/jobs/applications/$applicationId',
  );

  Future<AirmiusJson> submitPublicRecruitingInterest(
    int jobId,
    AirmiusJson body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/public/recruiting/jobs/$jobId/interest',
    body: body,
    headers: {
      if (idempotencyKey != null && idempotencyKey.trim().isNotEmpty)
        'Idempotency-Key': idempotencyKey.trim(),
    },
  );

  Future<AirmiusJson> submitPublicAgencyRequest(
    AirmiusJson body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/public/agency/requests',
    body: body,
    headers: {
      if (idempotencyKey != null && idempotencyKey.trim().isNotEmpty)
        'Idempotency-Key': idempotencyKey.trim(),
    },
  );

  Future<AirmiusJson> sponsorWorkspace({int? sponsorId, int? partnershipId}) => _json(
    'GET',
    '/api/v1/sponsor-workspace',
    query: {
      if (sponsorId != null) 'sponsor_id': '$sponsorId',
      if (partnershipId != null) 'partnership_id': '$partnershipId',
    },
  );

  Future<AirmiusJson> updateSponsorWorkspaceProfile(
    AirmiusJson body, {
    int? sponsorId,
  }) => _json(
    'PUT',
    '/api/v1/sponsor-workspace/profile',
    body: {...body, 'sponsor_id': ?sponsorId},
  );

  Future<AirmiusJson> createSponsorPartnership(AirmiusJson body) =>
      _json('POST', '/api/v1/sponsor-workspace/partnerships', body: body);

  Future<AirmiusJson> withdrawSponsorPartnership(int partnershipId) =>
      _json('DELETE', '/api/v1/sponsor-workspace/partnerships/$partnershipId');

  Future<AirmiusJson> inviteSponsorTeamMember(AirmiusJson body) =>
      _json('POST', '/api/v1/sponsor-workspace/team', body: body);

  Future<AirmiusJson> answerSponsorTeamInvitation(
    int membershipId, {
    required bool accept,
  }) => _json(
    'POST',
    '/api/v1/sponsor-workspace/team/$membershipId/${accept ? 'accept' : 'decline'}',
  );

  Future<AirmiusJson> updateSponsorTeamMember(int membershipId, String role) =>
      _json(
        'PATCH',
        '/api/v1/sponsor-workspace/team/$membershipId',
        body: {'role': role, 'confirmed': true},
      );

  Future<AirmiusJson> transferSponsorOwnership(int membershipId) => _json(
    'POST',
    '/api/v1/sponsor-workspace/team/$membershipId/transfer-ownership',
    body: {'confirmed': true},
  );

  Future<AirmiusJson> removeSponsorTeamMember(int membershipId) => _json(
    'DELETE',
    '/api/v1/sponsor-workspace/team/$membershipId',
    body: {'confirmed': true},
  );

  Future<AirmiusJson> createSponsorDeliverable(
    int sponsorId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/sponsor-management/$sponsorId/deliverables',
    body: body,
  );

  Future<AirmiusJson> notifySponsorDeliverable(
    int sponsorId,
    int id,
    int clubId,
  ) => _json(
    'POST',
    '/api/v1/sponsor-management/$sponsorId/deliverables/$id/notify',
    body: {'club_id': clubId},
  );

  Future<AirmiusJson> updateSponsorDeliverable(
    int sponsorId,
    int deliverableId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/sponsor-management/$sponsorId/deliverables/$deliverableId',
    body: body,
  );

  Future<AirmiusJson> deleteSponsorDeliverable(
    int sponsorId,
    int deliverableId,
  ) => _json(
    'DELETE',
    '/api/v1/sponsor-management/$sponsorId/deliverables/$deliverableId',
  );

  Future<AirmiusJson> clubJobs(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/jobs');

  Future<AirmiusJson> createClubJob(int clubId, AirmiusJson body) =>
      _json('POST', '/api/v1/clubs/$clubId/jobs', body: body);

  Future<AirmiusJson> updateClubJob(int clubId, int jobId, AirmiusJson body) =>
      _json('PUT', '/api/v1/clubs/$clubId/jobs/$jobId', body: body);

  Future<AirmiusJson> deleteClubJob(int clubId, int jobId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/jobs/$jobId');

  Future<AirmiusJson> recruitingPipeline({
    String? status,
    int? jobId,
    String? query,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/recruiting-pipeline',
    query: {
      'page': '$page',
      if (status != null && status.isNotEmpty) 'status': status,
      if (jobId != null && jobId > 0) 'job_id': '$jobId',
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
    },
  );

  Future<AirmiusJson> updateRecruitingApplication(
    int applicationId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/recruiting-pipeline/applications/$applicationId',
    body: body,
  );

  Future<AirmiusJson> deleteRecruitingApplication(int applicationId) => _json(
    'DELETE',
    '/api/v1/recruiting-pipeline/applications/$applicationId',
  );

  Future<AirmiusJson> openRecruitingApplicationChat(int applicationId) => _json(
    'POST',
    '/api/v1/recruiting-pipeline/applications/$applicationId/chat',
  );

  Future<AirmiusJson> publicClubs({
    String? query,
    String? sport,
    String? location,
  }) => _json(
    'GET',
    '/api/v1/public/clubs',
    query: {
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (sport != null && sport.trim().isNotEmpty) 'sport': sport.trim(),
      if (location != null && location.trim().isNotEmpty)
        'location': location.trim(),
    },
  );

  Future<AirmiusJson> clubNewsletterSubscribers(int clubId, {int page = 1}) =>
      _json(
        'GET',
        '/api/v1/clubs/$clubId/newsletter/subscribers',
        query: {'subscribers_page': '$page'},
      );

  Future<AirmiusJson> suppressClubNewsletterAddress(
    int clubId, {
    required String email,
    String reason = 'manual',
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/newsletter/suppressions',
    body: {'email': email.trim(), 'reason': reason},
  );

  Future<AirmiusJson> sendClubNewsletter(
    int clubId, {
    required String subject,
    required String body,
    required String idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/newsletter/send',
    body: {
      'subject': subject.trim(),
      'body': body.trim(),
      'idempotency_key': idempotencyKey,
    },
  );

  Future<AirmiusJson> markClubNewsletterDeliveryBounced(
    int clubId,
    int deliveryId, {
    required String bounceType,
    String failureReason = '',
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/newsletter/deliveries/$deliveryId/bounce',
    body: {
      'bounce_type': bounceType,
      if (failureReason.trim().isNotEmpty)
        'failure_reason': failureReason.trim(),
    },
  );

  Future<AirmiusJson> clubNewsletterStatus(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/newsletter/status');

  Future<AirmiusJson> unsubscribeClubNewsletter(int clubId) =>
      _json('DELETE', '/api/v1/clubs/$clubId/newsletter/subscription');

  Future<AirmiusJson> subscribeClubNewsletter({
    required int clubId,
    required String email,
    String name = '',
  }) => _json(
    'POST',
    '/api/v1/public/clubs/$clubId/newsletter',
    body: {
      'email': email.trim(),
      if (name.trim().isNotEmpty) 'name': name.trim(),
      'privacy_consent': true,
      'website': '',
    },
  );

  Future<AirmiusJson> publicMarketplace({
    String? query,
    String? category,
    String catalogGroup = '',
    String catalogSubcategory = '',
    String sport = '',
    String? sort,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/public/marketplace',
    query: {
      if (catalogGroup.isNotEmpty) 'catalog_group': catalogGroup,
      if (catalogSubcategory.isNotEmpty)
        'catalog_subcategory': catalogSubcategory,
      if (sport.isNotEmpty) 'sport': sport,
      'page': '$page',
      if (query != null && query.trim().isNotEmpty) 'search': query.trim(),
      if (category != null && category.trim().isNotEmpty)
        'category': category.trim(),
      if (sort != null && sort.trim().isNotEmpty) 'sort': sort.trim(),
    },
  );

  Future<AirmiusJson> publicLearningCourses({
    String? query,
    String? category,
    String? level,
    String? price,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/public/learning/courses',
    query: {
      'page': '$page',
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (category != null && category.trim().isNotEmpty)
        'category': category.trim(),
      if (level != null && level.trim().isNotEmpty) 'level': level.trim(),
      if (price != null && price.trim().isNotEmpty) 'price': price.trim(),
    },
  );

  Future<AirmiusJson> publicCertificate(String code) => _json(
    'GET',
    '/api/v1/public/learning/certificates/${Uri.encodeComponent(code.trim())}',
  );

  Future<AirmiusJson> editorialPosts({
    String? query,
    String? status,
    String? contentLocale,
    int page = 1,
  }) => _json(
    'GET',
    '/api/v1/editorial/posts',
    query: {
      'page': '$page',
      if (contentLocale != null && contentLocale != 'all')
        'content_locale': contentLocale,
      if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
      if (status != null && status.trim().isNotEmpty) 'status': status.trim(),
    },
  );

  Future<AirmiusJson> createEditorialPost(AirmiusJson body) =>
      _json('POST', '/api/v1/editorial/posts', body: body);

  Future<AirmiusJson> previewEditorialPost(String content) =>
      _json('POST', '/api/v1/editorial/preview', body: {'content': content});

  Future<AirmiusJson> updateEditorialPost(int postId, AirmiusJson body) =>
      _json('PUT', '/api/v1/editorial/posts/$postId', body: body);

  Future<AirmiusJson> deleteEditorialPost(int postId) =>
      _json('DELETE', '/api/v1/editorial/posts/$postId');

  Future<AirmiusJson> createEditorialCategory(AirmiusJson body) =>
      _json('POST', '/api/v1/editorial/categories', body: body);

  Future<AirmiusJson> updateEditorialCategory(
    int categoryId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/editorial/categories/$categoryId', body: body);

  Future<AirmiusJson> deleteEditorialCategory(int categoryId) =>
      _json('DELETE', '/api/v1/editorial/categories/$categoryId');

  Future<AirmiusJson> sponsorManagement({
    int? sponsorId,
    int? partnershipId,
    int? page,
    int? partnershipsPage,
    int? clubsPage,
    String search = '',
    String scope = 'all',
    String partnershipSearch = '',
    String clubSearch = '',
    bool clubPicker = false,
  }) => _json(
    'GET',
    '/api/v1/sponsor-management',
    query: {
      if (sponsorId != null) 'sponsor_id': sponsorId.toString(),
      if (partnershipId != null) 'partnership_id': partnershipId.toString(),
      if (page != null) 'page': page.toString(),
      if (partnershipsPage != null)
        'partnerships_page': partnershipsPage.toString(),
      if (clubsPage != null) 'clubs_page': clubsPage.toString(),
      if (search.trim().isNotEmpty) 'q': search.trim(),
      if (scope != 'all') 'scope': scope,
      if (partnershipSearch.trim().isNotEmpty)
        'partnership_query': partnershipSearch.trim(),
      if (clubSearch.trim().isNotEmpty) 'club_query': clubSearch.trim(),
      if (clubPicker) 'club_picker': '1',
    },
  );

  Future<AirmiusJson> sponsorInquiries({int? sponsorId}) => _json(
    'GET',
    '/api/v1/sponsor-inquiries${sponsorId == null ? '' : '?sponsor_id=$sponsorId'}',
  );

  Future<AirmiusJson> createSponsorInquiry(AirmiusJson body) =>
      _json('POST', '/api/v1/sponsor-inquiries', body: body);

  Future<AirmiusJson> respondSponsorInquiry(
    int id,
    String decision,
    String note,
  ) => _json(
    'POST',
    '/api/v1/sponsor-inquiries/$id/respond',
    body: {'decision': decision, 'note': note},
  );

  Future<AirmiusJson> withdrawSponsorInquiry(int id) =>
      _json('DELETE', '/api/v1/sponsor-inquiries/$id');

  Future<AirmiusJson> deleteSponsorInquiryForRecipient(int id) =>
      _json('DELETE', '/api/v1/sponsor-inquiries/$id/recipient');

  Future<AirmiusJson> createManagedSponsor(AirmiusJson body) =>
      _json('POST', '/api/v1/sponsor-management', body: body);

  Future<AirmiusJson> updateManagedSponsor(int sponsorId, AirmiusJson body) =>
      _json('PUT', '/api/v1/sponsor-management/$sponsorId', body: body);

  Future<AirmiusJson> reviewManagedSponsor(
    int sponsorId, {
    required String decision,
    String? note,
  }) => _json(
    'POST',
    '/api/v1/sponsor-management/$sponsorId/review',
    body: {'decision': decision, 'note': note},
  );

  Future<AirmiusJson> deleteManagedSponsor(int sponsorId) =>
      _json('DELETE', '/api/v1/sponsor-management/$sponsorId');

  Future<AirmiusJson> decideSponsorPartnership(
    int partnershipId, {
    required bool approve,
    String? note,
  }) => _json(
    'POST',
    '/api/v1/sponsor-management/partnerships/$partnershipId/decision',
    body: {
      'decision': approve ? 'approve' : 'reject',
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
    },
  );

  Future<AirmiusJson> rideLocations(
    String query, {
    bool area = false,
    String locale = 'de',
  }) => _json(
    'GET',
    '/api/v1/rides/locations',
    query: {'q': query, 'area': area ? '1' : '0', 'locale': locale},
  );

  Future<AirmiusJson> ride(int rideId) => _json('GET', '/api/v1/rides/$rideId');

  Future<AirmiusJson> rides({
    String fromQuery = '',
    String toQuery = '',
    int radiusKm = 0,
    Map<String, dynamic>? fromLocation,
    Map<String, dynamic>? toLocation,
  }) => _json(
    'GET',
    '/api/v1/rides',
    query: {
      'from_q': fromQuery,
      'to_q': toQuery,
      'radius_km': '$radiusKm',
      if (fromLocation != null) ...{
        'from_lat': '${fromLocation['latitude']}',
        'from_lng': '${fromLocation['longitude']}',
      },
      if (toLocation != null) ...{
        'to_lat': '${toLocation['latitude']}',
        'to_lng': '${toLocation['longitude']}',
      },
    },
  );

  Future<AirmiusJson> createRide(AirmiusJson body) =>
      _json('POST', '/api/v1/rides', body: body);

  Future<AirmiusJson> updateRide(int rideId, AirmiusJson body) =>
      _json('PUT', '/api/v1/rides/$rideId', body: body);

  Future<AirmiusJson> requestRide(
    int rideId, {
    String? message,
    int? priceVersion,
    bool priceAcknowledged = false,
  }) => _json(
    'POST',
    '/api/v1/rides/$rideId/join',
    body: {
      'price_version': ?priceVersion,
      'price_acknowledged': priceAcknowledged,
      if (message != null && message.trim().isNotEmpty)
        'message': message.trim(),
    },
  );

  Future<AirmiusJson> confirmRidePrice(int rideId, int version) => _json(
    'POST',
    '/api/v1/rides/$rideId/price/confirm',
    body: {'price_version': version, 'price_acknowledged': true},
  );

  Future<AirmiusJson> leaveRide(int rideId) =>
      _json('POST', '/api/v1/rides/$rideId/leave');

  Future<AirmiusJson> approveRideRequest(int rideId, int userId) =>
      _json('POST', '/api/v1/rides/$rideId/requests/$userId/approve');

  Future<AirmiusJson> rejectRideRequest(int rideId, int userId) =>
      _json('POST', '/api/v1/rides/$rideId/requests/$userId/reject');

  Future<AirmiusJson> removeRideMember(int rideId, int userId) =>
      _json('DELETE', '/api/v1/rides/$rideId/members/$userId');

  Future<AirmiusJson> deleteRide(int rideId) =>
      _json('DELETE', '/api/v1/rides/$rideId');

  Future<AirmiusJson> inviteFriend({String? email, int? userId}) => _json(
    'POST',
    '/api/v1/friends/invitations',
    body: {
      if (email != null && email.trim().isNotEmpty) 'email': email.trim(),
      'user_id': ?userId,
    },
  );

  Future<AirmiusJson> friendInvitationByToken(String token) => _json(
    'GET',
    '/api/v1/friends/invitations/token/${Uri.encodeComponent(token)}',
  );

  Future<AirmiusJson> acceptFriendInvitationByToken(String token) => _json(
    'POST',
    '/api/v1/friends/invitations/token/${Uri.encodeComponent(token)}/accept',
  );

  Future<AirmiusJson> declineFriendInvitationByToken(String token) => _json(
    'POST',
    '/api/v1/friends/invitations/token/${Uri.encodeComponent(token)}/decline',
  );

  Future<AirmiusJson> acceptFriendInvitation(int invitationId) =>
      _json('POST', '/api/v1/friends/invitations/$invitationId/accept');

  Future<AirmiusJson> declineFriendInvitation(int invitationId) =>
      _json('POST', '/api/v1/friends/invitations/$invitationId/decline');

  Future<AirmiusJson> withdrawFriendInvitation(int invitationId) =>
      _json('DELETE', '/api/v1/friends/invitations/$invitationId');

  Future<AirmiusJson> removeFriend(int userId) =>
      _json('DELETE', '/api/v1/friends/$userId');

  Future<AirmiusJson> commerceProducts({
    int page = 1,
    int perPage = 50,
    String? search,
    String? category,
    String catalogGroup = '',
    String catalogSubcategory = '',
    String sport = '',
    int? minPriceCents,
    int? maxPriceCents,
    double? minRating,
    String sort = 'newest',
  }) => _json(
    'GET',
    '/api/v1/commerce/products',
    query: {
      if (catalogGroup.isNotEmpty) 'catalog_group': catalogGroup,
      if (catalogSubcategory.isNotEmpty)
        'catalog_subcategory': catalogSubcategory,
      if (sport.isNotEmpty) 'sport': sport,
      'page': '$page',
      'per_page': '$perPage',
      if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      if (category != null && category.isNotEmpty) 'category': category,
      if (minPriceCents != null) 'min_price_cents': '$minPriceCents',
      if (maxPriceCents != null) 'max_price_cents': '$maxPriceCents',
      if (minRating != null && minRating > 0) 'min_rating': '$minRating',
      if (sort != 'newest') 'sort': sort,
    },
  );

  Future<AirmiusJson> commerceProduct(int productId) =>
      _json('GET', '/api/v1/commerce/products/$productId');

  Future<AirmiusJson> commerceProductReviews(int productId, {int page = 1}) =>
      _json(
        'GET',
        '/api/v1/commerce/products/$productId/reviews',
        query: {'page': '$page'},
      );

  Future<AirmiusJson> createCommerceProductReview(
    int productId, {
    required int rating,
    String? title,
    String? body,
  }) => _json(
    'POST',
    '/api/v1/commerce/products/$productId/reviews',
    body: {
      'rating': rating,
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      if (body != null && body.trim().isNotEmpty) 'body': body.trim(),
    },
  );

  Future<AirmiusJson> commerceWishlist({int page = 1, int perPage = 50}) =>
      _json(
        'GET',
        '/api/v1/commerce/wishlist',
        query: {'page': '$page', 'per_page': '$perPage'},
      );

  Future<AirmiusJson> addCommerceWishlist(int productId) =>
      _json('POST', '/api/v1/commerce/products/$productId/wishlist');

  Future<AirmiusJson> removeCommerceWishlist(int productId) =>
      _json('DELETE', '/api/v1/commerce/products/$productId/wishlist');

  Future<AirmiusJson> shipCommerceProductItem(
    int productId,
    int itemId,
    AirmiusJson body, {
    int? clubId,
  }) => _json(
    'PATCH',
    '/api/v1/commerce/seller/products/$productId/shipments/$itemId',
    body: {...body, 'club_id': ?clubId},
  );

  Future<AirmiusJson> commerceProductLogistics(int productId, {int? clubId}) =>
      _json(
        'GET',
        '/api/v1/commerce/seller/products/$productId/logistics',
        query: {if (clubId != null) 'club_id': '$clubId'},
      );

  Future<AirmiusJson> saveCommerceProductLogistics(
    int productId,
    AirmiusJson body, {
    int? clubId,
  }) => _json(
    'PUT',
    '/api/v1/commerce/seller/products/$productId/logistics',
    body: {...body, 'club_id': ?clubId},
  );

  Future<AirmiusJson> commerceCart({
    String? couponCode,
    String? shippingCountry,
    String? shippingState,
    String? shippingPostalCode,
    String? shippingCity,
    String? customerType,
    String? customerCompany,
    String? customerVatId,
  }) => _json(
    'GET',
    '/api/v1/commerce/cart',
    query: {
      if (couponCode != null && couponCode.trim().isNotEmpty)
        'coupon_code': couponCode.trim(),
      if (shippingCountry != null && shippingCountry.trim().isNotEmpty)
        'shipping_country': shippingCountry.trim().toUpperCase(),
      if (shippingState != null && shippingState.trim().isNotEmpty)
        'shipping_state': shippingState.trim(),
      if (shippingPostalCode != null && shippingPostalCode.trim().isNotEmpty)
        'shipping_postal_code': shippingPostalCode.trim(),
      if (shippingCity != null && shippingCity.trim().isNotEmpty)
        'shipping_city': shippingCity.trim(),
      if (customerType != null && customerType.trim().isNotEmpty)
        'customer_type': customerType.trim(),
      if (customerCompany != null && customerCompany.trim().isNotEmpty)
        'customer_company': customerCompany.trim(),
      if (customerVatId != null && customerVatId.trim().isNotEmpty)
        'customer_vat_id': customerVatId.trim(),
    },
  );

  Future<AirmiusJson> addCommerceCartItem(
    int productId, {
    int quantity = 1,
    String variantKey = '',
  }) => _json(
    'POST',
    '/api/v1/commerce/cart/items/$productId',
    body: {'quantity': quantity, 'variant_key': variantKey},
  );

  Future<AirmiusJson> updateCommerceCartItem(
    int itemId, {
    required int quantity,
  }) => _json(
    'PATCH',
    '/api/v1/commerce/cart/items/$itemId',
    body: {'quantity': quantity},
  );

  Future<AirmiusJson> removeCommerceCartItem(int itemId) =>
      _json('DELETE', '/api/v1/commerce/cart/items/$itemId');

  Future<AirmiusJson> checkoutCommerceCart(
    AirmiusJson body, {
    String? idempotencyKey,
  }) => _json(
    'POST',
    '/api/v1/commerce/cart/checkout',
    body: body,
    headers: {'Idempotency-Key': ?idempotencyKey},
  );

  Future<AirmiusJson> commerceTeamBulkOrders({
    int page = 1,
    int perPage = 50,
    int? clubId,
    int? teamId,
    String? choices,
  }) => _json(
    'GET',
    '/api/v1/commerce/team-bulk-orders',
    query: {
      'choices': ?choices,
      'page': '$page',
      'per_page': '$perPage',
      if (clubId != null) 'club_id': '$clubId',
      if (teamId != null) 'team_id': '$teamId',
    },
  );

  Future<AirmiusJson> createCommerceTeamBulkOrder(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/team-bulk-orders', body: body);

  Future<AirmiusJson> commerceTeamBulkOrder(int bulkOrderId) =>
      _json('GET', '/api/v1/commerce/team-bulk-orders/$bulkOrderId');

  Future<AirmiusJson> saveCommerceTeamBulkOrderItem(
    int bulkOrderId, {
    required int quantity,
    AirmiusJson? personalization,
  }) => _json(
    'POST',
    '/api/v1/commerce/team-bulk-orders/$bulkOrderId/items',
    body: {
      'quantity': quantity,
      if (personalization != null && personalization.isNotEmpty)
        'personalization': personalization,
    },
  );

  Future<AirmiusJson> commerceTeamBulkOrderSupplierExport(int bulkOrderId) =>
      _json(
        'GET',
        '/api/v1/commerce/team-bulk-orders/$bulkOrderId/supplier-export',
      );

  Future<AirmiusJson> commerceOrders({int page = 1, int perPage = 50}) => _json(
    'GET',
    '/api/v1/commerce/orders',
    query: {'page': '$page', 'per_page': '$perPage'},
  );

  Future<AirmiusJson> commerceOrder(int orderId) =>
      _json('GET', '/api/v1/commerce/orders/$orderId');

  Future<AirmiusJson> changeCommerceOrderPaymentMethod(
    int orderId,
    String provider,
  ) => _json(
    'POST',
    '/api/v1/commerce/orders/$orderId/payment-method',
    body: {'provider': provider},
  );

  Future<AirmiusJson> cancelCommerceOrder(int orderId) =>
      _json('POST', '/api/v1/commerce/orders/$orderId/cancel');

  Future<AirmiusJson> reportCommerceOrderIssue(
    int orderId, {
    required String note,
  }) => _json(
    'POST',
    '/api/v1/commerce/orders/$orderId/issue',
    body: {'issue_note': note.trim()},
  );

  Future<AirmiusJson> requestCommerceOrderReturn(
    int orderId, {
    required String reason,
    int? itemId,
    int quantity = 1,
  }) => _json(
    'POST',
    '/api/v1/commerce/orders/$orderId/returns',
    body: {
      'reason': reason.trim(),
      'quantity': quantity,
      'commerce_order_item_id': ?itemId,
    },
  );

  Future<AirmiusJson> commerceSellerDashboard({
    int? sponsorId,
    int? clubId,
    int? productsPage,
    int? productsPerPage,
  }) => _json(
    'GET',
    clubId == null
        ? '/api/v1/commerce/seller'
        : '/api/v1/clubs/$clubId/shop',
    query: {
      if (sponsorId != null) 'sponsor_id': '$sponsorId',
      if (clubId == null && productsPage != null) 'products_page': '$productsPage',
      if (clubId == null && productsPerPage != null)
        'products_per_page': '$productsPerPage',
    },
  );

  Future<AirmiusJson> submitClubBankAccount(
    int clubId,
    String holder,
    String iban,
  ) => _json(
    'PUT',
    '/api/v1/clubs/$clubId/shop/payout-account',
    body: {'holder': holder, 'iban': iban},
  );

  Future<AirmiusJson> fulfillClubOrderItem(
    int clubId,
    int itemId,
    String status,
  ) => _json(
    'PATCH',
    '/api/v1/clubs/$clubId/shop/items/$itemId',
    body: {'status': status},
  );

  Future<AirmiusJson> submitCommerceSellerApplication(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/seller/application', body: body);

  Future<AirmiusJson> clubAdvertising(int clubId) =>
      _json('GET', '/api/v1/clubs/$clubId/advertising');

  Future<AirmiusJson> updateCommerceProviderProfile(AirmiusJson body) =>
      _json('PUT', '/api/v1/commerce/seller/provider-profile', body: body);

  Future<AirmiusJson> createCommerceProviderLocation(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/seller/provider-locations', body: body);

  Future<AirmiusJson> updateCommerceProviderLocation(
    int locationId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/commerce/seller/provider-locations/$locationId',
    body: body,
  );

  Future<AirmiusJson> deleteCommerceProviderLocation(
    int locationId, {
    int? clubId,
  }) => _json(
    'DELETE',
    '/api/v1/commerce/seller/provider-locations/$locationId',
    query: {if (clubId != null) 'club_id': '$clubId'},
  );

  Future<AirmiusJson> updateCommercePayoutProfile(AirmiusJson body) =>
      _json('PUT', '/api/v1/commerce/seller/payout-profile', body: body);

  Future<AirmiusJson> requestCommercePayout({
    required String method,
    String? notes,
  }) => _json(
    'POST',
    '/api/v1/commerce/seller/payouts',
    body: {
      'method': method,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    },
  );

  Future<AirmiusJson> createCommerceSellerProduct(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/seller/products', body: body);

  Future<AirmiusJson> updateCommerceSellerProduct(
    int productId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/commerce/seller/products/$productId', body: body);

  Future<AirmiusJson> updateCommerceSellerProductStatus(
    int productId,
    String status, {
    int? clubId,
  }) => _json(
    'PATCH',
    '/api/v1/commerce/seller/products/$productId/status',
    body: {'status': status, 'club_id': ?clubId},
  );

  Future<AirmiusJson> deleteCommerceSellerProduct(
    int productId, {
    int? clubId,
  }) => _json(
    'DELETE',
    '/api/v1/commerce/seller/products/$productId',
    query: {if (clubId != null) 'club_id': '$clubId'},
  );

  Future<AirmiusJson> createCommerceCampaign(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/seller/campaigns', body: body);

  Future<AirmiusJson> startCommerceCampaignPayment(
    int campaignId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/commerce/seller/campaigns/$campaignId/payment',
    body: body,
  );

  Future<AirmiusJson> updateCommerceCampaign(
    int campaignId,
    AirmiusJson body,
  ) =>
      _json('PUT', '/api/v1/commerce/seller/campaigns/$campaignId', body: body);

  Future<AirmiusJson> updateCommerceCampaignStatus(
    int campaignId,
    String status,
  ) => _json(
    'PATCH',
    '/api/v1/commerce/seller/campaigns/$campaignId/status',
    body: {'status': status},
  );

  Future<AirmiusJson> deleteCommerceCampaign(int campaignId) => _json(
    'DELETE',
    '/api/v1/commerce/seller/campaigns/$campaignId',
    body: {'confirmation': 'delete'},
  );

  Future<AirmiusJson> websiteProject(int id, {int page = 1}) => _json(
    'GET',
    '/api/v1/commerce/website-requests/$id',
    query: {'page': '$page'},
  );

  Future<AirmiusJson> sendWebsiteProjectMessage(int id, AirmiusJson body) =>
      _json(
        'POST',
        '/api/v1/commerce/website-requests/$id/messages',
        body: body,
      );

  Future<AirmiusJson> updateWebsiteProject(int id, AirmiusJson body) =>
      _json('PATCH', '/api/v1/commerce/website-requests/$id', body: body);

  Future<AirmiusJson> removeWebsiteDraftAttachment(int id, int attachmentId) =>
      _json(
        'DELETE',
        '/api/v1/commerce/website-requests/$id/draft-attachments/$attachmentId',
      );

  Future<AirmiusJson> withdrawWebsiteProject(int id) =>
      _json('POST', '/api/v1/commerce/website-requests/$id/withdraw');

  Future<AirmiusJson> createCommerceWebsiteRequest(AirmiusJson body) =>
      _json('POST', '/api/v1/commerce/seller/website-requests', body: body);

  Future<AirmiusJson> sendSupportContact(AirmiusJson body) =>
      _json('POST', '/api/v1/support/contact', body: body);

  Future<AirmiusJson> supportTickets({bool hidden = false}) => _json(
    'GET',
    '/api/v1/support/tickets',
    query: {if (hidden) 'hidden': '1'},
  );

  Future<AirmiusJson> withdrawSupportTicket(int id) =>
      _json('POST', '/api/v1/support/tickets/$id/withdraw');

  Future<AirmiusJson> setSupportTicketVisibility(
    int id, {
    required bool hidden,
  }) => _json(
    'PATCH',
    '/api/v1/support/tickets/$id/visibility',
    body: {'hidden': hidden},
  );

  Future<AirmiusJson> createSupportTicket(AirmiusJson body) =>
      _json('POST', '/api/v1/support/tickets', body: body);

  Future<AirmiusJson> supportTicket(int ticketId) =>
      _json('GET', '/api/v1/support/tickets/$ticketId');

  Future<AirmiusJson> replySupportTicket(
    int ticketId,
    String body, {
    String? submissionId,
  }) => _json(
    'POST',
    '/api/v1/support/tickets/$ticketId/messages',
    body: {'body': body, 'submission_id': ?submissionId},
  );

  Future<AirmiusJson> adminSupportTickets({
    String? query,
    String? status,
    String? priority,
    String? category,
    int? clubId,
    String inbox = 'general',
    bool overdue = false,
    int? page,
    int? tenantPage,
  }) => _json(
    'GET',
    '/api/v1/admin/support/tickets',
    query: {
      'inbox': inbox,
      if (tenantPage != null) 'tenant_page': tenantPage.toString(),
      if (tenantPage != null) 'tenant_per_page': '25',
      if (query != null && query.trim().isNotEmpty) 'query': query.trim(),
      if (category != null && category.isNotEmpty) 'category': category,
      if (clubId != null) 'club_id': '$clubId',
      if (page != null) 'page': page.toString(),
      if (page != null) 'per_page': '25',
      if (status != null && status.isNotEmpty) 'status': status,
      if (priority != null && priority.isNotEmpty) 'priority': priority,
      if (overdue) 'overdue': '1',
    },
  );

  Future<AirmiusJson> adminUpdateSupportTicket(
    int ticketId,
    AirmiusJson body,
  ) => _json('PATCH', '/api/v1/admin/support/tickets/$ticketId', body: body);

  Future<AirmiusJson> updateSupportInboxPreferences(bool enabled) => _json(
    'PATCH',
    '/api/v1/support/inbox-preferences',
    body: {'support_admin_alerts': enabled},
  );

  Future<AirmiusJson> sendPublicContact(AirmiusJson body) =>
      _json('POST', '/api/v1/public/contact', body: body);

  Future<AirmiusJson> adminCommerceDashboard({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/commerce', query: query);

  Future<AirmiusJson> adminPlatformDashboard({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/platform', query: query);

  Future<AirmiusJson> adminCreatePlatformUser(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/platform/users', body: body);

  Future<AirmiusJson> adminUpdateUserStatus(int userId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/platform/users/$userId/status', body: body);

  Future<AirmiusJson> adminMembers({
    int page = 1,
    String search = '',
    String status = 'all',
    String inactiveStage = 'all',
    int? warningsPage,
    String warningsCategory = 'all',
  }) => _json(
    'GET',
    '/api/v1/admin/members',
    query: {
      if (warningsPage != null) ...{
        'warnings_page': '$warningsPage',
        'warnings_category': warningsCategory,
        'warnings_q': search,
      },
      'page': '$page',
      'inactive_page': '$page',
      'search': search,
      'inactive_search': search,
      'status': status,
      'inactive_stage': inactiveStage,
    },
  );

  Future<AirmiusJson> adminSendInactivityNotice(int id, String stage) => _json(
    'POST',
    '/api/v1/admin/members/$id/inactivity-notice',
    body: {'stage': stage},
  );

  Future<AirmiusJson> adminMediaGuidelines() =>
      _json('GET', '/api/v1/admin/media-guidelines');

  Future<AirmiusJson> adminMember(int id) =>
      _json('GET', '/api/v1/admin/members/$id');
  Future<AirmiusJson> adminUpdateMember(int id, AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/members/$id', body: body);
  Future<AirmiusJson> adminDeleteMember(int id) =>
      _json('DELETE', '/api/v1/admin/members/$id');

  Future<AirmiusJson> adminOperations({String? workspace}) => _json(
    'GET',
    '/api/v1/admin/operations',
    query: {'workspace': ?workspace},
  );

  Future<AirmiusJson> adminClubWorkspace(
    int clubId, {
    Map<String, String> pages = const {},
  }) => _json('GET', '/api/v1/admin/clubs/$clubId', query: pages);

  Future<AirmiusJson> adminUpdateClub(int clubId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/clubs/$clubId', body: body);

  Future<AirmiusJson> conversationByPublicId(String id) =>
      _json('GET', '/api/v1/chat/conversations/${Uri.encodeComponent(id)}');

  Future<AirmiusJson> adminClubs({
    int page = 1,
    String query = '',
    String? verification,
  }) => _json(
    'GET',
    '/api/v1/admin/clubs',
    query: {'page': '$page', 'query': query, 'verification': ?verification},
  );

  Future<AirmiusJson> adminDeleteClub(int id, String confirmationName) => _json(
    'DELETE',
    '/api/v1/admin/clubs/$id',
    body: {'confirmation_name': confirmationName},
  );

  Future<AirmiusJson> adminProductAnalytics(int days) =>
      _json('GET', '/api/v1/admin/product-analytics', query: {'days': '$days'});

  Future<AirmiusJson> trainerResignationStatus() =>
      _json('GET', '/api/v1/trainer-resignation');
  Future<AirmiusJson> resignTrainer({int? teamId}) => _json(
    'POST',
    '/api/v1/trainer-resignation',
    body: {'confirmed': true, 'team_id': ?teamId},
  );

  Future<AirmiusJson> adminTrainerApplications({
    int? applicationId,
    int page = 1,
    String? status,
    String? query,
  }) => _json(
    'GET',
    '/api/v1/admin/trainer-applications',
    query: {
      'page': '$page',
      'status': ?status,
      if (query != null && query.trim().isNotEmpty) 'query': query.trim(),
      if (applicationId != null) 'application_id': '$applicationId',
    },
  );

  Future<AirmiusJson> adminReviewTrainer(
    int id, {
    required bool approve,
    required String notes,
  }) => _json(
    'PUT',
    '/api/v1/admin/trainer-applications/$id/${approve ? 'approve' : 'reject'}',
    body: {'review_notes': notes},
  );

  Future<AirmiusJson> adminRevokeTrainer(
    int id, {
    required String notes,
  }) => _json(
    'PUT',
    '/api/v1/admin/trainer-applications/$id/revoke',
    body: {'review_notes': notes},
  );

  Future<AirmiusJson> adminSponsorApplications({
    int? applicationId,
    int page = 1,
    String? status,
    String? query,
  }) => _json(
    'GET',
    '/api/v1/admin/sponsor-applications',
    query: {
      'page': '$page',
      'status': ?status,
      if (query != null && query.trim().isNotEmpty) 'query': query.trim(),
      if (applicationId != null) 'application_id': '$applicationId',
    },
  );

  Future<AirmiusJson> adminReviewSponsor(
    int id, {
    required bool approve,
    required String notes,
  }) => _json(
    'PUT',
    '/api/v1/admin/sponsor-applications/$id/${approve ? 'approve' : 'reject'}',
    body: {'review_notes': notes},
  );

  Future<AirmiusJson> adminUpdateClubVerification(int clubId, String status) =>
      _json(
        'PATCH',
        '/api/v1/admin/platform/clubs/$clubId/verification-status',
        body: {'verification_status': status},
      );

  Future<AirmiusJson> adminApproveClub(int clubId, AirmiusJson body) => _json(
    'PATCH',
    '/api/v1/admin/platform/clubs/$clubId/approve',
    body: body,
  );

  Future<AirmiusJson> adminRejectClub(int clubId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/platform/clubs/$clubId/reject', body: body);

  Future<AirmiusJson> adminCreateSport(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/platform/sports', body: body);

  Future<AirmiusJson> adminUpdateSport(int sportId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/platform/sports/$sportId', body: body);

  Future<AirmiusJson> adminDeleteSport(int sportId) => _json(
    'DELETE',
    '/api/v1/admin/platform/sports/$sportId',
    body: {'confirmation': 'delete'},
  );

  Future<AirmiusJson> adminCreateBadge(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/platform/badges', body: body);

  Future<AirmiusJson> adminUpdateBadge(int badgeId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/platform/badges/$badgeId', body: body);

  Future<AirmiusJson> adminDeleteBadge(int badgeId) =>
      _json('DELETE', '/api/v1/admin/platform/badges/$badgeId');

  Future<AirmiusJson> adminCreateRole(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/platform/roles', body: body);

  Future<AirmiusJson> adminRoleAssignments(Map<String, String> query) =>
      _json('GET', '/api/v1/admin/platform/role-assignments', query: query);

  Future<AirmiusJson> adminAssignUserRoles(int userId, AirmiusJson body) =>
      _json(
        'PATCH',
        '/api/v1/admin/platform/role-assignments/$userId',
        body: body,
      );

  Future<AirmiusJson> adminUpdateRole(int roleId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/platform/roles/$roleId', body: body);

  Future<AirmiusJson> adminDeleteRole(int roleId) =>
      _json('DELETE', '/api/v1/admin/platform/roles/$roleId');

  Future<AirmiusJson> adminCreatePermission(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/platform/permissions', body: body);

  Future<AirmiusJson> adminUpdateModerationFlag(int flagId, AirmiusJson body) =>
      _json(
        'PATCH',
        '/api/v1/admin/platform/moderation/flags/$flagId',
        body: body,
      );

  Future<AirmiusJson> adminUpdateModerationReport(
    int reportId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/platform/moderation/reports/$reportId',
    body: body,
  );

  Future<AirmiusJson> adminDecideModerationAppeal(
    int reportId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/platform/moderation/reports/$reportId/appeal',
    body: body,
  );

  Future<AirmiusJson> adminUpdateGamificationRule(
    int ruleId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/platform/gamification-rules/$ruleId',
    body: body,
  );

  Future<AirmiusJson> adminCommerceLocations({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/commerce/locations', query: query);

  Future<AirmiusJson> adminCommerceAdReport({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/commerce/ad-report', query: query);

  Future<AirmiusJson> adminCommerceOssReport() =>
      _json('GET', '/api/v1/admin/commerce/oss-report');

  Future<AirmiusJson> adminClubPayouts({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/commerce/club-payouts', query: query);

  Future<AirmiusJson> reviewClubPayoutAccount(int accountId, AirmiusJson data) =>
      _json(
        'PUT',
        '/api/v1/admin/commerce/club-payouts/accounts/$accountId',
        body: data,
      );

  Future<AirmiusJson> transferClubPayoutItem(int itemId, AirmiusJson data) =>
      _json(
        'POST',
        '/api/v1/admin/commerce/club-payouts/items/$itemId',
        body: data,
      );

  Future<AirmiusJson> adminCommerceCatalog({
    Map<String, String> query = const {},
  }) => _json('GET', '/api/v1/admin/commerce/catalog', query: query);

  Future<AirmiusJson> adminUpdatePublicContactRequest(
    int requestId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/public-contact-requests/$requestId',
    body: body,
  );

  Future<AirmiusJson> adminCommerceExport() =>
      _json('GET', '/api/v1/admin/commerce/export');

  Future<String> adminCommerceExportCsv({
    String search = '',
    String status = '',
  }) async {
    const path = '/api/v1/admin/commerce/export';
    try {
      final response = await transport.send(
        AirmiusApiRequest(
          method: 'GET',
          path: path,
          query: {
            'format': 'csv',
            if (search.trim().isNotEmpty) 'orders_search': search.trim(),
            if (status.isNotEmpty) 'orders_status': status,
          },
          headers: {..._headers, 'Accept': 'text/csv'},
        ),
      );
      if (!response.ok) {
        throw AirmiusApiException(
          statusCode: response.statusCode,
          body: response.body,
          path: path,
        );
      }
      final contentType = response.headers.entries
          .where((entry) => entry.key.toLowerCase() == 'content-type')
          .map((entry) => entry.value.toLowerCase())
          .firstOrNull;
      if (response.statusCode != 200 ||
          contentType?.split(';').first.trim() != 'text/csv') {
        throw const AirmiusApiException(
          statusCode: 502,
          body: 'Commerce export unavailable.',
          path: path,
        );
      }
      return response.body;
    } on AirmiusApiException {
      rethrow;
    } catch (_) {
      throw const AirmiusApiException(
        statusCode: 0,
        body: 'Commerce export unavailable.',
        path: path,
      );
    }
  }

  Future<AirmiusJson> adminCreateCommerceProduct(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/products', body: body);

  Future<AirmiusJson> adminBulkCommerceProducts(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/products/bulk', body: body);

  Future<AirmiusJson> adminEditCommerceProduct(
    int productId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/admin/commerce/products/$productId', body: body);

  Future<AirmiusJson> adminDeleteCommerceProduct(int productId) =>
      _json('DELETE', '/api/v1/admin/commerce/products/$productId');

  Future<AirmiusJson> adminAdjustCommerceProductStock(
    int productId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/admin/commerce/products/$productId/stock',
    body: body,
  );

  Future<AirmiusJson> adminUpdateCommerceProduct(
    int productId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/products/$productId/status',
    body: body,
  );

  Future<AirmiusJson> adminCreateCommerceCoupon(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/coupons', body: body);

  Future<AirmiusJson> adminUpdateCommerceCoupon(
    int couponId,
    AirmiusJson body,
  ) => _json('PATCH', '/api/v1/admin/commerce/coupons/$couponId', body: body);

  Future<AirmiusJson> adminDeleteCommerceCoupon(int couponId) =>
      _json('DELETE', '/api/v1/admin/commerce/coupons/$couponId');

  Future<AirmiusJson> adminCreateCommerceAddon(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/addons', body: body);

  Future<AirmiusJson> adminUpdateCommerceAddon(int addonId, AirmiusJson body) =>
      _json('PATCH', '/api/v1/admin/commerce/addons/$addonId', body: body);

  Future<AirmiusJson> adminCreateCommerceTaxRate(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/tax-rates', body: body);

  Future<AirmiusJson> adminUpdateCommerceTaxRate(
    int taxRateId,
    AirmiusJson body,
  ) =>
      _json('PATCH', '/api/v1/admin/commerce/tax-rates/$taxRateId', body: body);

  Future<AirmiusJson> adminCreateCommerceShippingRate(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/shipping-rates', body: body);

  Future<AirmiusJson> adminUpdateCommerceShippingRate(
    int shippingRateId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/shipping-rates/$shippingRateId',
    body: body,
  );

  Future<AirmiusJson> adminUpdateSellerApplication(
    int applicationId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/seller-applications/$applicationId',
    body: body,
  );

  Future<AirmiusJson> adminUpdateWebsiteRequest(
    int requestId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/website-requests/$requestId',
    body: body,
  );

  Future<AirmiusJson> adminCreateCommerceCampaign(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/campaigns', body: body);

  Future<AirmiusJson> adminEditCommerceCampaign(
    int campaignId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/admin/commerce/campaigns/$campaignId', body: body);

  Future<AirmiusJson> adminUpdateCampaign(int campaignId, AirmiusJson body) =>
      _json(
        'PATCH',
        '/api/v1/admin/commerce/campaigns/$campaignId/status',
        body: body,
      );

  Future<AirmiusJson> adminMarkCommerceOrderPaid(
    int orderId, {
    AirmiusJson? body,
  }) => _json(
    'POST',
    '/api/v1/admin/commerce/orders/$orderId/mark-paid',
    body: body,
  );

  Future<AirmiusJson> adminUpdateCommerceShipping(
    int orderId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/orders/$orderId/shipping',
    body: body,
  );

  Future<AirmiusJson> adminUpdateCommerceOrderIssue(
    int orderId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/orders/$orderId/issue',
    body: body,
  );

  Future<AirmiusJson> adminReplyCommerceOrderIssue(
    int orderId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/admin/commerce/orders/$orderId/issue/reply',
    body: body,
  );

  Future<AirmiusJson> adminRefundCommerceOrder(int orderId, AirmiusJson body) =>
      _json(
        'POST',
        '/api/v1/admin/commerce/orders/$orderId/refund',
        body: body,
      );

  Future<AirmiusJson> adminCommerceOrderDocuments(int orderId) =>
      _json('GET', '/api/v1/admin/commerce/orders/$orderId/documents');

  Future<AirmiusJson> adminUpdateCommerceReturn(
    int returnId,
    AirmiusJson body,
  ) => _json('PATCH', '/api/v1/admin/commerce/returns/$returnId', body: body);

  Future<AirmiusJson> adminCreateCommercePayout(int userId, AirmiusJson body) =>
      _json('POST', '/api/v1/admin/commerce/payouts/users/$userId', body: body);

  Future<AirmiusJson> adminMarkCommercePayoutPaid(
    int payoutId, {
    String? notes,
  }) => _json(
    'PATCH',
    '/api/v1/admin/commerce/payouts/$payoutId/paid',
    body: {'notes': notes},
  );

  Future<AirmiusJson> adminUpdateCommercePayoutProfile(
    int profileId,
    AirmiusJson body,
  ) => _json(
    'PATCH',
    '/api/v1/admin/commerce/payout-profiles/$profileId',
    body: body,
  );

  Future<AirmiusJson> adminUpdateCommerceVisuals(AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/commerce/marketplace-visuals', body: body);

  Future<AirmiusJson> adminUpdateCommerceCommissions(AirmiusJson body) => _json(
    'PUT',
    '/api/v1/admin/commerce/marketplace-commissions',
    body: body,
  );

  Future<AirmiusJson> adminUpdateCommerceSettings(AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/commerce/settings', body: body);

  Future<AirmiusJson> adminBackofficeDashboard({
    Map<String, int> pages = const {},
    String userSubscriptionsQuery = '',
    String userSubscriptionsStatus = '',
    String pendingTransfersQuery = '',
    String clubSubscriptionsQuery = '',
    String subscriptionInvoicesQuery = '',
    String subscriptionInvoicesStatus = '',
    int contractsPage = 1,
    String contractsStatus = 'all',
    String contractsCategory = 'all',
    String contractsQuery = '',
  }) => _json(
    'GET',
    '/api/v1/admin/backoffice',
    query: {
      'include_directory': '0',
      for (final list in [
        'user_subscriptions',
        'club_subscriptions',
        'pending_transfers',
        'subscription_invoices',
        'payments',
        'invoices',
      ])
        if (pages.containsKey(list))
          (list == 'invoices' ? 'page' : '${list}_page'): '${pages[list]}',
      if (userSubscriptionsQuery.trim().isNotEmpty)
        'user_subscriptions_q': userSubscriptionsQuery.trim(),
      if (userSubscriptionsStatus.isNotEmpty)
        'user_subscriptions_status': userSubscriptionsStatus,
      if (pendingTransfersQuery.trim().isNotEmpty)
        'pending_transfers_q': pendingTransfersQuery.trim(),
      if (clubSubscriptionsQuery.trim().isNotEmpty)
        'club_subscriptions_q': clubSubscriptionsQuery.trim(),
      if (subscriptionInvoicesQuery.trim().isNotEmpty)
        'subscription_invoices_q': subscriptionInvoicesQuery.trim(),
      if (subscriptionInvoicesStatus.isNotEmpty)
        'subscription_invoices_status': subscriptionInvoicesStatus,
      'contracts_page': '$contractsPage',
      'contracts_status': contractsStatus,
      'contracts_category': contractsCategory,
      if (contractsQuery.trim().isNotEmpty)
        'contracts_q': contractsQuery.trim(),
    },
  );

  Future<AirmiusJson> adminBackofficeLookup(
    String kind, {
    String query = '',
    int page = 1,
    int? clubId,
    int? userId,
  }) => _json(
    'GET',
    '/api/v1/admin/backoffice',
    query: {
      'lookup': kind,
      'q': query.trim(),
      'page': '$page',
      if (clubId != null) 'club_id': '$clubId',
      if (userId != null) 'user_id': '$userId',
    },
  );

  Future<AirmiusJson> adminBackofficeDocument(String type, int id) => _json(
    'GET',
    '/api/v1/admin/backoffice',
    query: {'document_type': type, 'document_id': '$id'},
  );

  Future<AirmiusJson> adminUpdateSubscriptionPlan(
    int planId,
    AirmiusJson body,
  ) => _json('PATCH', '/api/v1/admin/backoffice/plans/$planId', body: body);

  Future<AirmiusJson> adminAssignUserSubscription(
    int userId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/admin/backoffice/users/$userId/subscription',
    body: body,
  );

  Future<AirmiusJson> adminAssignClubSubscription(
    int clubId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/admin/backoffice/clubs/$clubId/subscription',
    body: body,
  );

  Future<AirmiusJson> adminCancelUserSubscription(
    int subscriptionId, {
    String mode = 'period_end',
  }) => _json(
    'POST',
    '/api/v1/admin/backoffice/user-subscriptions/$subscriptionId/cancel',
    body: {'mode': mode},
  );

  Future<AirmiusJson> adminRenewUserSubscription(
    int subscriptionId, {
    int months = 1,
  }) => _json(
    'POST',
    '/api/v1/admin/backoffice/user-subscriptions/$subscriptionId/renew',
    body: {'months': months},
  );

  Future<AirmiusJson> adminCancelClubSubscription(
    int subscriptionId, {
    String mode = 'period_end',
  }) => _json(
    'POST',
    '/api/v1/admin/backoffice/club-subscriptions/$subscriptionId/cancel',
    body: {'mode': mode},
  );

  Future<AirmiusJson> adminRenewClubSubscription(
    int subscriptionId, {
    int months = 1,
  }) => _json(
    'POST',
    '/api/v1/admin/backoffice/club-subscriptions/$subscriptionId/renew',
    body: {'months': months},
  );

  Future<AirmiusJson> adminMarkSubscriptionTransferPaid(int checkoutId) =>
      _json('POST', '/api/v1/admin/backoffice/transfers/$checkoutId/mark-paid');

  Future<AirmiusJson> adminMarkSubscriptionInvoicePaid(int invoiceId) => _json(
    'POST',
    '/api/v1/admin/backoffice/subscription-invoices/$invoiceId/mark-paid',
  );

  Future<AirmiusJson> adminCreatePayment(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/backoffice/payments', body: body);

  Future<AirmiusJson> adminDeletePayment(int paymentId) =>
      _json('DELETE', '/api/v1/admin/backoffice/payments/$paymentId');

  Future<AirmiusJson> adminCreateInvoice(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/backoffice/invoices', body: body);

  Future<AirmiusJson> adminUpdateInvoiceStatus(int invoiceId, String status) =>
      _json(
        'PATCH',
        '/api/v1/admin/backoffice/invoices/$invoiceId/status',
        body: {'status': status},
      );

  Future<AirmiusJson> adminDeleteInvoice(int invoiceId) =>
      _json('DELETE', '/api/v1/admin/backoffice/invoices/$invoiceId');

  Future<AirmiusJson> adminCreateContract(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/backoffice/contracts', body: body);

  Future<AirmiusJson> adminUpdateContract(int contractId, AirmiusJson body) =>
      _json(
        'PATCH',
        '/api/v1/admin/backoffice/contracts/$contractId',
        body: body,
      );

  Future<AirmiusJson> adminDeleteContract(int contractId) =>
      _json('DELETE', '/api/v1/admin/backoffice/contracts/$contractId');

  Future<AirmiusJson> adminOutfitDashboard({
    int? subscriptionsPage,
    int? deliveriesPage,
  }) => _json(
    'GET',
    '/api/v1/admin/outfits',
    query: {
      if (subscriptionsPage != null || deliveriesPage != null) 'per_page': '25',
      if (subscriptionsPage != null) 'subscriptions_page': '$subscriptionsPage',
      if (deliveriesPage != null) 'deliveries_page': '$deliveriesPage',
    },
  );

  Future<AirmiusJson> adminCreateOutfitPlan(AirmiusJson body) =>
      _json('POST', '/api/v1/admin/outfits/plans', body: body);

  Future<AirmiusJson> adminUpdateOutfitPlan(int planId, AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/outfits/plans/$planId', body: body);

  Future<AirmiusJson> adminDeleteOutfitPlan(int planId) =>
      _json('DELETE', '/api/v1/admin/outfits/plans/$planId');

  Future<AirmiusJson> adminUpdateOutfitVisuals(String heroSource) => _json(
    'POST',
    '/api/v1/admin/outfits/visuals',
    body: {'hero_source': heroSource},
  );

  Future<AirmiusJson> adminMarkOutfitSubscriptionPaid(
    int subscriptionId, {
    String? note,
  }) => _json(
    'POST',
    '/api/v1/admin/outfits/subscriptions/$subscriptionId/mark-paid',
    body: {'payment_note': ?note},
  );

  Future<AirmiusJson> adminMarkOutfitSubscriptionUnpaid(
    int subscriptionId, {
    String? dueAt,
    String? reason,
  }) => _json(
    'POST',
    '/api/v1/admin/outfits/subscriptions/$subscriptionId/mark-unpaid',
    body: {'payment_due_at': ?dueAt, 'reason': ?reason},
  );

  Future<AirmiusJson> adminUpdateOutfitShippingAddress(
    int subscriptionId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/admin/outfits/subscriptions/$subscriptionId/shipping-address',
    body: body,
  );

  Future<AirmiusJson> adminSendOutfitPaymentReminder(int subscriptionId) =>
      _json(
        'POST',
        '/api/v1/admin/outfits/subscriptions/$subscriptionId/payment-reminder',
      );

  Future<AirmiusJson> adminCancelOutfitSubscription(
    int subscriptionId, {
    String? reason,
  }) => _json(
    'POST',
    '/api/v1/admin/outfits/subscriptions/$subscriptionId/cancel',
    body: {'reason': ?reason},
  );

  Future<AirmiusJson> adminDeleteOutfitSubscription(int subscriptionId) =>
      _json(
        'DELETE',
        '/api/v1/admin/outfits/subscriptions/$subscriptionId',
        body: {'confirmation': 'delete'},
      );

  Future<AirmiusJson> adminUpdateOutfitDelivery(
    int deliveryId,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/admin/outfits/deliveries/$deliveryId', body: body);

  Future<AirmiusJson> adminUpdateOutfitDeliveryIssue(
    int deliveryId,
    AirmiusJson body,
  ) => _json(
    'PUT',
    '/api/v1/admin/outfits/deliveries/$deliveryId/issue',
    body: body,
  );

  Future<AirmiusJson> adminMarkOutfitDeliveryShipped(
    int deliveryId,
    AirmiusJson body,
  ) => _json(
    'POST',
    '/api/v1/admin/outfits/deliveries/$deliveryId/shipped',
    body: body,
  );

  Future<AirmiusJson> adminMarkOutfitDeliveryDelivered(int deliveryId) =>
      _json('POST', '/api/v1/admin/outfits/deliveries/$deliveryId/delivered');

  Future<AirmiusJson> adminDeleteOutfitDelivery(int deliveryId) => _json(
    'DELETE',
    '/api/v1/admin/outfits/deliveries/$deliveryId',
    body: {'confirmation': 'delete'},
  );

  Future<AirmiusJson> adminMailDashboard({
    String? status,
    String? type,
    int? page,
    String? auditCategory,
    String? queueName,
    int? auditPage,
    int? jobsPage,
    int? groupsPage,
    int? failuresPage,
  }) => _json(
    'GET',
    '/api/v1/admin/mail',
    query: {
      if (status != null && status.isNotEmpty) 'status': status,
      if (type != null && type.isNotEmpty) 'type': type,
      if (page != null) 'page': '$page',
      if (page != null) 'per_page': '20',
      if (auditCategory != null && auditCategory.isNotEmpty)
        'audit_category': auditCategory,
      if (queueName != null && queueName.isNotEmpty) 'queue_name': queueName,
      if (auditPage != null && auditPage > 1) 'audit_page': '$auditPage',
      if (jobsPage != null && jobsPage > 1) 'jobs_page': '$jobsPage',
      if (groupsPage != null && groupsPage > 1) 'groups_page': '$groupsPage',
      if (failuresPage != null && failuresPage > 1)
        'failures_page': '$failuresPage',
    },
  );

  Future<AirmiusJson> adminUpdateMailPreferences(AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/mail/preferences', body: body);

  Future<AirmiusJson> adminUpdateMailSender(
    String category,
    AirmiusJson body,
  ) => _json('PUT', '/api/v1/admin/mail/senders/$category', body: body);

  Future<AirmiusJson> adminTestMailSender(String category) =>
      _json('POST', '/api/v1/admin/mail/senders/$category/test');

  Future<AirmiusJson> adminResendMailDelivery(
    int deliveryId,
    String category,
  ) => _json(
    'POST',
    '/api/v1/admin/mail/deliveries/$deliveryId/resend',
    body: {'category': category},
  );

  Future<AirmiusJson> adminResolveMailDelivery(int deliveryId) =>
      _json('PUT', '/api/v1/admin/mail/deliveries/$deliveryId/resolve');

  Future<AirmiusJson> adminSystemDashboard({String? month}) => _json(
    'GET',
    '/api/v1/admin/system',
    query: {if (month != null && month.isNotEmpty) 'month': month},
  );

  Future<AirmiusJson> adminUpdateSystemSettings(AirmiusJson body) =>
      _json('PUT', '/api/v1/admin/system/settings', body: body);

  Future<AirmiusJson> outfitSubscriptions() =>
      _json('GET', '/api/v1/outfit-subscriptions');

  Future<AirmiusJson> updateOutfitStyleProfile(AirmiusJson body) =>
      _json('PUT', '/api/v1/outfit-subscriptions/style-profile', body: body);

  Future<AirmiusJson> subscribeOutfitPlan(int planId, AirmiusJson body) =>
      _json('POST', '/api/v1/outfit-subscriptions/plans/$planId', body: body);

  Future<AirmiusJson> pauseOutfitSubscription(int subscriptionId) =>
      _json('POST', '/api/v1/outfit-subscriptions/$subscriptionId/pause');

  Future<AirmiusJson> resumeOutfitSubscription(int subscriptionId) =>
      _json('POST', '/api/v1/outfit-subscriptions/$subscriptionId/resume');

  Future<AirmiusJson> cancelOutfitSubscription(int subscriptionId) =>
      _json('POST', '/api/v1/outfit-subscriptions/$subscriptionId/cancel');

  Future<AirmiusJson> reportOutfitDeliveryIssue(
    int deliveryId, {
    required String type,
    required String description,
    String? requestedResolution,
    String? exchangeSize,
  }) => _json(
    'POST',
    '/api/v1/outfit-deliveries/$deliveryId/issue',
    body: {
      'issue_type': type,
      'issue_description': description.trim(),
      if (requestedResolution != null && requestedResolution.trim().isNotEmpty)
        'issue_requested_resolution': requestedResolution.trim(),
      if (exchangeSize != null && exchangeSize.trim().isNotEmpty)
        'issue_exchange_size': exchangeSize.trim(),
    },
  );

  Future<AirmiusJson> settings() => _json('GET', '/api/v1/settings');

  Future<AirmiusJson> privacyCenter() => _json('GET', '/api/v1/privacy');

  Future<AirmiusJson> updateSettings(AirmiusJson body) =>
      _json('PATCH', '/api/v1/settings', body: body);

  Future<AirmiusJson> privacyExport({bool includeNutrition = false}) => _json(
    'GET',
    '/api/v1/privacy/export',
    query: {if (includeNutrition) 'include_nutrition': '1'},
  );

  Future<AirmiusJson> correctPrivacy(AirmiusJson body) =>
      _json('PATCH', '/api/v1/privacy/correction', body: body);

  Future<AirmiusJson> withdrawPrivacyConsents(List<String> consents) => _json(
    'POST',
    '/api/v1/privacy/withdraw-consents',
    body: {'consents': consents},
  );

  Future<AirmiusJson> requestDataErasureCode({
    required String identity,
    required List<String> categories,
  }) => _json(
    'POST',
    '/api/v1/privacy/data-erasure-code',
    body: {'identity': identity.trim(), 'categories': categories},
  );

  Future<AirmiusJson> erasePersonalData({
    required String code,
    required List<String> categories,
  }) => _json(
    'POST',
    '/api/v1/privacy/data-erasure',
    body: {'code': code.trim(), 'categories': categories},
  );

  Future<AirmiusJson> subscriptionPlans({String? targetActor}) => _json(
    'GET',
    '/api/v1/subscription-plans',
    query: {
      if (targetActor != null && targetActor.trim().isNotEmpty)
        'target_actor': targetActor.trim(),
    },
  );

  Future<AirmiusJson> subscriptions() => _json('GET', '/api/v1/subscriptions');

  Future<AirmiusJson> startSubscriptionCheckout(
    int planId, {
    required String provider,
    required String billingInterval,
    required bool acceptedTerms,
    int? clubId,
    String? couponCode,
  }) => _json(
    'POST',
    '/api/v1/subscription-plans/$planId/checkout',
    body: {
      'provider': provider,
      'billing_interval': billingInterval,
      'accepted_terms': acceptedTerms,
      'club_id': ?clubId,
      if (couponCode != null && couponCode.trim().isNotEmpty)
        'coupon_code': couponCode.trim(),
    },
  );

  Future<AirmiusJson> subscriptionCheckout(int checkoutId) =>
      _json('GET', '/api/v1/subscription-checkouts/$checkoutId');

  Future<AirmiusJson> cancelSubscriptionCheckout(int checkoutId) =>
      _json('POST', '/api/v1/subscription-checkouts/$checkoutId/cancel');

  Future<AirmiusJson> cancelUserSubscription(
    int subscriptionId, {
    String mode = 'period_end',
  }) => _json(
    'POST',
    '/api/v1/subscriptions/user/$subscriptionId/cancel',
    body: {'mode': mode},
  );

  Future<AirmiusJson> renewUserSubscription(
    int subscriptionId, {
    int months = 1,
  }) => _json(
    'POST',
    '/api/v1/subscriptions/user/$subscriptionId/renew',
    body: {'months': months},
  );

  Future<AirmiusJson> cancelClubSubscription(
    int clubId,
    int subscriptionId, {
    String mode = 'period_end',
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/subscriptions/$subscriptionId/cancel',
    body: {'mode': mode},
  );

  Future<AirmiusJson> renewClubSubscription(
    int clubId,
    int subscriptionId, {
    int months = 1,
  }) => _json(
    'POST',
    '/api/v1/clubs/$clubId/subscriptions/$subscriptionId/renew',
    body: {'months': months},
  );

  Future<AirmiusJson> invoices({int page = 1}) =>
      _json('GET', '/api/v1/billing/invoices', query: {'page': '$page'});

  Future<AirmiusJson> invoice(int invoiceId, {String? kind}) => _json(
    'GET',
    '/api/v1/billing/invoices/$invoiceId',
    query: kind == null ? const {} : {'kind': kind},
  );

  Future<AirmiusJson> invoiceQuestion(int invoiceId, String message) => _json(
    'POST',
    '/api/v1/billing/invoices/club_invoice/$invoiceId/question',
    body: {'message': message},
  );

  Future<AirmiusJson> mobileSync({AirmiusJson? body}) =>
      _json(body == null ? 'GET' : 'POST', '/api/v1/mobile/sync', body: body);

  Future<AirmiusJson> registerPushDevice(AirmiusJson body) =>
      _json('POST', '/api/v1/mobile/push-devices', body: body);

  Future<AirmiusJson> unregisterPushDevice(String deviceId) => _json(
    'DELETE',
    '/api/v1/mobile/push-devices/${Uri.encodeComponent(deviceId)}',
  );

  Future<AirmiusJson> _json(
    String method,
    String path, {
    AirmiusJson? body,
    Map<String, String> query = const {},
    AirmiusHeaders headers = const {},
  }) async {
    try {
      final response = await transport.send(
        AirmiusApiRequest(
          method: method,
          path: path,
          body: body,
          query: query,
          headers: {..._headers, ...headers},
        ),
      );
      if (!response.ok) {
        throw AirmiusApiException(
          statusCode: response.statusCode,
          body: response.body,
          path: path,
        );
      }
      // Signed AI previews must be returned verbatim, including nested paths.
      if (path == '/api/v1/training/ai/plans/preview' ||
          path.startsWith('/api/v1/training/ai/generations/')) {
        return response.json;
      }
      return _normalizeMediaUrls(response.json) as AirmiusJson;
    } catch (error) {
      if (error is AirmiusApiException) rethrow;
      throw AirmiusApiException(
        statusCode: _networkStatus(error),
        body: error.toString(),
        path: path,
      );
    }
  }

  AirmiusHeaders get _headers => {
    'Accept': 'application/json',
    'Content-Type': 'application/json; charset=utf-8',
    'X-Airmius-Locale': locale,
    'X-Airmius-Utc-Offset-Minutes': DateTime.now().timeZoneOffset.inMinutes
        .toString(),
    if (token != null && token!.isNotEmpty) 'Authorization': 'Bearer $token',
  };

  int _networkStatus(Object error) {
    final text = error.toString().toLowerCase();
    if (text.contains('status=599') || text.contains('http 599')) return 599;
    if (text.contains('progress')) return 0;
    return 0;
  }

  Object? _normalizeMediaUrls(Object? value) {
    if (value is List) {
      return value.map(_normalizeMediaUrls).toList();
    }
    if (value is Map<String, dynamic>) {
      return value.map((key, item) {
        if (item is String && _isMediaUrlKey(key)) {
          return MapEntry(key, _absoluteMediaUrl(item));
        }
        if (key == 'path' && item is String) {
          return MapEntry(key, _absoluteMediaUrl(item));
        }
        if (key == 'thumbnail_path' && item is String) {
          return MapEntry(key, _absoluteMediaUrl(item));
        }
        if (item is String && key.toLowerCase().endsWith('_path')) {
          return MapEntry(key, _absoluteMediaUrl(item));
        }
        return MapEntry(key, _normalizeMediaUrls(item));
      });
    }
    return value;
  }

  bool _isMediaUrlKey(String key) {
    final normalized = key.toLowerCase();
    return normalized.endsWith('_url') ||
        normalized.endsWith('_thumb') ||
        normalized.endsWith('_path') ||
        normalized == 'url' ||
        normalized == 'path' ||
        normalized == 'avatar_url' ||
        normalized == 'avatar_thumb' ||
        normalized == 'profile_photo_url' ||
        normalized == 'profile_photo_thumb' ||
        normalized == 'media_url' ||
        normalized == 'media_thumbnail_url' ||
        normalized == 'thumbnail_url';
  }

  String _absoluteMediaUrl(String value) {
    final trimmed = value.trim();
    if (trimmed.isEmpty || trimmed.startsWith('data:image/')) return trimmed;

    final origin = Uri.tryParse(baseUrl);
    if (origin == null || !origin.hasScheme || origin.host.isEmpty) {
      return trimmed;
    }

    final absolute = Uri.tryParse(trimmed);
    if (absolute != null && absolute.hasScheme && absolute.host.isNotEmpty) {
      if (_isLocalMediaHost(absolute.host)) {
        return origin
            .replace(
              path: absolute.path,
              query: absolute.query.isEmpty ? null : absolute.query,
              fragment: null,
            )
            .toString();
      }
      return trimmed;
    }

    if (trimmed.startsWith('/')) {
      return origin
          .replace(
            path: _withBasePath(origin, absolute!.path),
            query: absolute.hasQuery ? absolute.query : null,
            fragment: absolute.hasFragment ? absolute.fragment : null,
          )
          .toString();
    }

    final cleanPath = trimmed.replaceFirst(RegExp(r'^/+'), '');
    final path =
        cleanPath.startsWith('storage/') ||
            cleanPath.startsWith('build/') ||
            cleanPath.startsWith('images/')
        ? '/$cleanPath'
        : '/storage/$cleanPath';

    return origin
        .replace(path: _withBasePath(origin, path), query: null, fragment: null)
        .toString();
  }

  String _withBasePath(Uri base, String path) {
    final cleanBase = base.path == '/'
        ? ''
        : base.path.replaceFirst(RegExp(r'/$'), '');
    if (cleanBase.isEmpty || path.startsWith('$cleanBase/')) return path;
    return '$cleanBase$path';
  }

  bool _isLocalMediaHost(String host) {
    final normalized = host.toLowerCase();
    return normalized == 'localhost' ||
        normalized == '127.0.0.1' ||
        normalized == '::1';
  }
}

class AirmiusApiException implements Exception {
  const AirmiusApiException({
    required this.statusCode,
    required this.body,
    required this.path,
  });

  final int statusCode;
  final String body;
  final String path;

  String get userMessage {
    final trimmed = body.trim();
    if (trimmed.isEmpty) return 'Serverfehler ($statusCode).';

    try {
      final decoded = jsonDecode(trimmed);
      if (decoded is Map<String, dynamic>) {
        if (statusCode == 422 &&
            path.contains('/training/ai/plans/preview') &&
            decoded['profile_estimate_allowed'] == true &&
            decoded['missing_profile_fields'] is List) {
          return 'Für diese Sportart fehlen Angaben im Sportprofil. Ergänze dein Sportprofil oder aktiviere im Formular „Vorsichtige Schätzwerte erlauben“. Eine neue Vorschau ist danach möglich.';
        }
        final errors = decoded['errors'];
        if (errors is Map<String, dynamic>) {
          for (final value in errors.values) {
            if (value is List && value.isNotEmpty) {
              final message = _safeServerMessage(value.first.toString());
              if (message != null) return message;
            }
            if (value is String && value.isNotEmpty) {
              final message = _safeServerMessage(value);
              if (message != null) return message;
            }
          }
        }

        final message = decoded['message'];
        if (message is String && message.trim().isNotEmpty) {
          final safe = _safeServerMessage(message);
          if (safe != null) return safe;
        }
      }
    } catch (_) {
      // Keep the plain text fallback below for non-JSON server responses.
    }

    return _safeServerMessage(trimmed) ?? 'Serverfehler ($statusCode).';
  }

  /// Do not surface framework diagnostics, SQL fragments or filesystem paths
  /// in a mobile toast. Validation messages remain available, while accidental
  /// debug responses fall back to a generic status-only message.
  String? _safeServerMessage(String value) {
    final trimmed = value.trim();
    if (trimmed.isEmpty ||
        trimmed.length > 180 ||
        const ['<', '{', '[', '"'].any(trimmed.startsWith)) {
      return null;
    }
    final lower = trimmed.toLowerCase();
    // Error payloads can contain signed links, authorization headers and
    // private search terms embedded in transport diagnostics.
    if (RegExp(
      r'(https?://|/shared-files/|/api/v1/|\bbearer\s+|\bbasic\s+[a-z0-9+/]+=*|(?:token|secret|password|signature|session[_-]?id|api[_-]?key|authorization|cookie)\s*[:=])',
    ).hasMatch(lower)) {
      return null;
    }
    final looksTechnical = RegExp(
      r'(sqlstate|stack\s*trace|traceback|fatal\s+error|\bexception\b|vendor[/\\]|\bat\s+[/\\]|select\s+.+\s+from|insert\s+into|update\s+.+\s+set|delete\s+from)',
    ).hasMatch(lower);
    return looksTechnical ? null : trimmed;
  }

  @override
  String toString() => 'AirmiusApiException($statusCode)';
}
