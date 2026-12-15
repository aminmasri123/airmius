import 'dart:io';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Paid access and invoice survive leaving and resuming', () async {
    await withTestAthlete((api, phase, orderKey, courseId) async {
      final order = (await api.commerceOrder(int.parse(orderKey)))['data'];
      final data = (await api.learningCourse(courseId!))['data'];
      final lessons = data['sections'][0]['lessons'] as List;
      expect(data['course']['is_free'], false);
      expect(data['course']['price_cents'], 4900);
      final doc = order['documents']['invoice'];
      if (phase == 'start') {
        expect(order['status'], 'pending');
        expect(doc['available'], false);
        expect(data['can_use_learning_room'], false);
        expect(data['enrollment'], isNull);
        expect(lessons.first['locked'], true);
        expect(lessons.first['content'], isNull);
        return;
      }
      expect(order['status'], 'completed');
      expect(data['can_use_learning_room'], true);
      expect(lessons.first['completed'], true);
      expect(lessons.last['completed'], false);
      expect(doc['available'], true);
      final link = Uri.parse(doc['url'] as String);
      expect(link.origin, Platform.environment['QA_BRIDGE_URL']);
      final http = HttpClient();
      try {
        final request = await http.getUrl(link);
        request.followRedirects = false;
        final response = await request.close();
        expect(response.statusCode, 200);
        expect(response.headers.contentType?.mimeType, 'application/pdf');
        final bytes = await response.fold<List<int>>(
          [],
          (all, part) => all..addAll(part),
        );
        expect(String.fromCharCodes(bytes.take(5)), '%PDF-');
      } finally {
        http.close(force: true);
      }
      stdout.writeln('AIRMIUS_QA_LOG_ID=${data['enrollment']['id']}');
    });
  });
}
