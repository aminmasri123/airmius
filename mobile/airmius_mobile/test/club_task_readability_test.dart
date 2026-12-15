import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/club_tasks_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';

import 'club_calendar_test.dart' show openCalendar;

void main() {
  for (final language in AirmiusLanguage.values) {
    testWidgets(
      'T37-07 distinguishes long assignee names at 200 percent in ${language.name}',
      (tester) async {
        const start = 'Alexandra-Louise Testperson mit langem Doppelnamen';
        const target = '$start Nord';
        Map<String, dynamic>? saved;
        await openCalendar(
          tester,
          language,
          textScale: 2,
          onRequest: (request) {
            if (!request.path.endsWith('/tasks')) return null;
            if (request.method == 'POST') {
              saved = request.body;
              return null;
            }
            return AirmiusApiResponse(
              statusCode: 200,
              body: jsonEncode({
                'data': [],
                'meta': {
                  'members': [
                    {'id': 11, 'name': '$start Süd'},
                    {'id': 12, 'name': target},
                  ],
                  'teams': [],
                },
              }),
            );
          },
        );
        final scope = AirmiusScope.of(
          tester.element(find.byType(ClubTasksScreen)),
        );
        Future<void> tap(Finder found) async {
          await tester.ensureVisible(found);
          await tester.pumpAndSettle();
          await tester.tap(found);
          await tester.pumpAndSettle();
        }

        void readable() {
          final label = find.text(target).first;
          final rich = find.descendant(
            of: label,
            matching: find.byType(RichText),
          );
          expect(
            tester.renderObject<RenderParagraph>(rich).didExceedMaxLines,
            isFalse,
          );
        }

        await tap(find.byKey(const ValueKey('calendar-add-task')));
        await tester.enterText(find.byType(TextFormField).first, 'Material');
        await tap(find.text(scope.t('clubTasks.editor.planning')));
        await tap(find.text(scope.t('clubTasks.unassigned')).first);
        await tester.enterText(
          find.widgetWithText(TextField, scope.t('membership.search')),
          'Nord',
        );
        tester.view.viewInsets = const FakeViewPadding(bottom: 300);
        await tester.pumpAndSettle();
        expect(find.text('$start Süd'), findsNothing);
        expect(find.text(target), findsOneWidget);
        await tap(
          find
              .descendant(
                of: find.byType(CheckboxListTile),
                matching: find.byType(Checkbox),
              )
              .first,
        );
        await tap(find.text(scope.t('clubTasks.applySelection')));
        tester.view.resetViewInsets();
        await tester.pumpAndSettle();
        readable();

        await tap(find.text(scope.t('clubTasks.editor.checklist')));
        await tap(
          find.widgetWithText(
            OutlinedButton,
            scope.t('clubTasks.checklistHint'),
          ),
        );
        await tester.enterText(
          find.widgetWithText(
            TextFormField,
            scope.t('clubTasks.checklistHint'),
          ),
          'Bälle',
        );
        await tap(find.byType(DropdownButtonFormField<int?>).last);
        await tap(find.text(target).last);
        readable();
        await tap(find.text(scope.t('common.save')));
        expect(saved?['participant_ids'], [12]);
        expect((saved?['checklist'] as List).single['assigned_to'], 12);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
