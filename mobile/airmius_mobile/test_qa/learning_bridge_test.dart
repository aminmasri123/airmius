import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Course notes, tutor replies and progress follow the learner', () async {
    await withTestAthlete((api, phase, digest, courseId) async {
      final id = courseId!;
      final data = (await api.learningCourse(id))['data'];
      final lessons = data['sections'][0]['lessons'] as List;
      final intro = lessons[0];
      final next = lessons[1];
      expect(data['can_use_learning_room'], true);
      expect(data['course']['requirements'], [
        'QA Voraussetzung für den Einstieg',
      ]);
      expect(intro['title'], 'QA Grundlagen');
      expect(intro['completed'], true);
      expect(next['notes'], isEmpty);
      expect(next['comments'], isEmpty);
      expect(intro['notes'].last['body'], 'Web private $digest');
      final question = (intro['comments'] as List).single;
      expect(question['body'], 'Question $digest');
      if (phase == 'start') {
        expect(intro['notes'], hasLength(1));
        expect(question['replies'], isEmpty);
        await api.addLearningNote(
          id,
          intro['id'] as int,
          'App private $digest',
        );
        return;
      }
      expect(intro['notes'], hasLength(2));
      expect(intro['notes'].first['body'], 'App private $digest');
      expect(question['status'], 'answered');
      expect((question['replies'] as List).single['body'], 'Answer $digest');
      await api.completeLearningLesson(id, next['id'] as int);
    });
  });
}
