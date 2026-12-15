import 'airmius_api_client.dart';
import 'airmius_api_models.dart';
import 'paged_choices.dart';

enum TeamChoiceMode { labels, chat, feed, exercise, training }

String teamChoiceLabel(JsonMap team) {
  final name = team['name']?.toString() ?? 'Team';
  final club = team['club'];
  final clubName =
      (team['club_name'] ?? (club is JsonMap ? club['name'] : null))
          ?.toString()
          .trim();
  return clubName == null || clubName.isEmpty ? name : '$name · $clubName';
}

extension AirmiusTeamChoices on AirmiusApiClient {
  Future<List<JsonMap>> teamChoices({
    TeamChoiceMode mode = TeamChoiceMode.labels,
    int? clubId,
    bool Function()? stillActive,
  }) async {
    final rows = await pagedChoices(
      path: '/api/v1/teams',
      fetch: (page) => teams(page: page, clubId: clubId, choices: mode.name),
      clubId: clubId,
      stillActive: stillActive,
    );
    return rows
        .where(
          (row) => switch (mode) {
            TeamChoiceMode.chat => row['viewer_is_member'] != false,
            TeamChoiceMode.feed => row['can_post'] != false,
            TeamChoiceMode.exercise =>
              row['can_create_training_exercises'] == true,
            TeamChoiceMode.training =>
              row['viewer_is_member'] == true || row['can_manage'] == true,
            TeamChoiceMode.labels => true,
          },
        )
        .toList();
  }
}
