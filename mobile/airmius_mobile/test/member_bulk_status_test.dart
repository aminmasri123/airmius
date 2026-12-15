import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_repositories.dart';

void main() {
  test(
    'bulk status sends only reviewed identities and reports each conflict',
    () async {
      final transport = _StatusTransport();
      final repository = AirmiusApiClubRepository(
        AirmiusApiClient(
          transport: transport,
          baseUrl: 'https://example.test',
          token: 'token',
        ),
      );
      final selected = [
        {'type': 'member', 'id': 7, 'previous_status': 'active'},
        {'type': 'external_member', 'id': 7, 'previous_status': 'active'},
      ];
      final result = await repository.updateClubMemberStatuses(
        9,
        'paused',
        selected,
      );
      expect(
        transport.requests.single.path,
        '/api/v1/clubs/9/membership/statuses',
      );
      expect(transport.requests.single.method, 'PUT');
      expect(transport.requests.single.body, {
        'membership_status': 'paused',
        'members': selected,
      });
      expect(result.map((r) => r['result']), ['updated', 'stale']);
      await expectLater(
        repository.updateClubMemberStatuses(9, 'paused', [selected.first]),
        throwsFormatException,
      );
    },
  );
}

class _StatusTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    return AirmiusApiResponse(
      statusCode: 200,
      body:
          '{"data":[{"type":"member","id":7,"result":"updated"},{"type":"external_member","id":7,"result":"stale"}]}',
    );
  }
}
