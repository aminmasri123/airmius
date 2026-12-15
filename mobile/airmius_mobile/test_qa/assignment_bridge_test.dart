import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('A graded legacy answer remains available for revision', () async {
    await withTestAthlete((api, phase, digest, courseId) async {
      final data = (await api.learningCourse(courseId!))['data'];
      final task = (data['assignments'] as List).single;
      final submission = task['submission'];
      expect(task['locked'], false);
      expect(submission['status'], 'needs_revision');
      expect(submission['score'], 0);
      expect(submission['grading_snapshot']['points'], 10);
      expect(submission['body'], 'Exercise $digest');
      expect(
        submission['attachment_url'],
        'https://example.test/answer/$digest',
      );
      expect(submission['feedback'], 'Feedback $digest');
    });
  });
}
