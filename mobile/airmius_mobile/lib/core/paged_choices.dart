import 'airmius_api_client.dart';
import 'airmius_api_models.dart';

// A failed or repeated page must not become a partial selection. Bound the
// request by the first last_page even while the underlying list is growing.
Future<List<JsonMap>> pagedChoices({
  required String path,
  required Future<JsonMap> Function(int page) fetch,
  int? clubId,
  bool Function()? stillActive,
}) async {
  final rows = <int, JsonMap>{};
  var last = 1;
  for (var page = 1; page <= last; page++) {
    if (stillActive?.call() == false) return const [];
    final response = await fetch(page);
    if (stillActive?.call() == false) return const [];
    final result = AirmiusPage<JsonMap>.fromJson(response, (row) => row);
    if (response['data'] is! List ||
        result.currentPage != page ||
        result.lastPage < 1) {
      throw AirmiusApiException(statusCode: 502, body: '', path: path);
    }
    if (page == 1 || result.lastPage < last) last = result.lastPage;
    for (final row in result.items) {
      final id = int.tryParse('${row['id']}');
      if (id == null || id < 1) continue;
      if (clubId != null && int.tryParse('${row['club_id']}') != clubId) {
        continue;
      }
      rows[id] = row;
    }
  }

  return rows.values.toList();
}
