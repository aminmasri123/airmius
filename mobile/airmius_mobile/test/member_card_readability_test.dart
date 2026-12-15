import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/member_card_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';

import 'member_card_club_test.dart' show openCard;

const _prefix = 'Leichtathletik und Laufsportgemeinschaft Bonn Test';
const _member = 'Alexandra-Louise Testperson mit langem Doppelnamen';

void main() {
  for (final language in AirmiusLanguage.values) {
    testWidgets(
      'T37-07 member card identifies both clubs at 200 percent in ${language.name}',
      (tester) async {
        final transport = _ClubNames();
        await openCard(tester, language, transport: transport);
        final scope = AirmiusScope.of(
          tester.element(find.byType(MemberCardScreen)),
        );
        final selector = find.byType(DropdownButtonFormField<int>);
        Future<void> check(String suffix) async {
          await tester.ensureVisible(selector);
          await tester.pumpAndSettle();
          final selected = find.descendant(
            of: selector,
            matching: find.text('$_prefix $suffix'),
          );
          final paragraph = tester.renderObject<RenderParagraph>(
            find.descendant(of: selected, matching: find.byType(RichText)),
          );
          expect(paragraph.didExceedMaxLines, isFalse);
          expect(tester.getSize(selected).height, greaterThan(80));
          expect(
            tester
                .getRect(selector)
                .contains(tester.getRect(selected).bottomCenter),
            isTrue,
          );
          expect(
            find.text(scope.t('membership.status.active')),
            findsOneWidget,
          );
          expect(find.text('active'), findsNothing);
          expect(
            find.textContaining(scope.t('membership.role.member')),
            findsWidgets,
          );
          expect(tester.getSize(find.text(_member)).width, greaterThan(250));
          expect(tester.takeException(), isNull);
        }

        await check('Nord');
        await tester.tap(selector);
        await tester.pumpAndSettle();
        final south = find.text('$_prefix Süd').last;
        await tester.ensureVisible(south);
        await tester.pumpAndSettle();
        await tester.tap(south);
        await tester.pumpAndSettle();
        await check('Süd');
        expect(transport.ids, [7, 8]);
      },
    );
  }
}

class _ClubNames implements AirmiusApiTransport {
  final ids = <int>[];
  static const clubs = [
    {'id': 7, 'name': '$_prefix Nord', 'is_member': true},
    {'id': 8, 'name': '$_prefix Süd', 'is_member': true},
  ];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final match = RegExp(r'/clubs/(\d+)/member-card$').firstMatch(request.path);
    if (match == null) {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': clubs}),
      );
    }
    final id = int.parse(match.group(1)!);
    ids.add(id);
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'club': clubs.singleWhere((c) => c['id'] == id),
          'member': {
            'name': _member,
            'membership_status': 'active',
            'role': 'member',
          },
          'token': {
            'value': 'test-token',
            'expires_at': DateTime.now()
                .toUtc()
                .add(const Duration(minutes: 5))
                .toIso8601String(),
          },
        },
      }),
    );
  }
}
