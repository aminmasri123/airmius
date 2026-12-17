import 'package:airmius_mobile/widgets/learning_lesson_attachments.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('classifies attachment kinds and hides generated uuid filenames', () {
    const uuidImage = {
      'name': 'd7c80a04-b89c-4ab3-b8c7-6d773410845d.webp',
      'url': 'https://example.test/d7c80a04-b89c-4ab3-b8c7-6d773410845d.webp',
    };
    const namedPdf = {
      'name': 'Trainingsplan Woche 1',
      'url': 'https://example.test/a1b2c3d4-1111-2222-3333-444455556666.pdf',
      'mime_type': 'application/pdf',
    };

    expect(learningAttachmentKind(uuidImage), LearningAttachmentKind.image);
    expect(isGeneratedUuidAttachmentName(uuidImage['name']!), isTrue);
    expect(learningAttachmentCaption(uuidImage), isEmpty);

    expect(learningAttachmentKind(namedPdf), LearningAttachmentKind.pdf);
    expect(learningAttachmentExtension(namedPdf), 'PDF');
    expect(learningAttachmentDisplayName(namedPdf), 'Trainingsplan Woche 1');
  });

  testWidgets('renders PDF attachment card with custom title and badge', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: LearningLessonAttachments(
            attachments: [
              {
                'name': 'Trainingsplan Woche 1',
                'url': 'https://example.test/a1b2c3d4-1111-2222-3333-444455556666.pdf',
                'mime_type': 'application/pdf',
              },
            ],
          ),
        ),
      ),
    );

    expect(find.text('Trainingsplan Woche 1'), findsOneWidget);
    expect(find.text('PDF'), findsOneWidget);
    expect(find.byIcon(Icons.picture_as_pdf_outlined), findsOneWidget);
  });
}
