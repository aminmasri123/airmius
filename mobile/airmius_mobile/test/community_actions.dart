part of 'widget_test.dart';

class _CommunityTransport implements AirmiusApiTransport {
  _CommunityTransport(this.reply);

  final Future<AirmiusApiResponse> Function(AirmiusApiRequest) reply;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) => reply(request);
}

void _communityActions() {
  const empty = AirmiusApiResponse(statusCode: 200, body: '{"data":[]}');
  const error = AirmiusApiResponse(statusCode: 403, body: '{}');

  Future<void> tap(WidgetTester tester, String label) async {
    final target = find.text(label);
    await tester.ensureVisible(target);
    await tester.pumpAndSettle();
    await tester.tap(target);
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  }

  testWidgets('Module 01 cancelling a private post clears the next draft', (
    tester,
  ) async {
    _setTestViewport(tester, const Size(390, 1400));
    var settings = 0;
    final transport = _CommunityTransport((request) async {
      if (request.path == '/api/v1/settings') {
        final audience = ++settings == 1 ? 'private' : 'public';
        return AirmiusApiResponse(
          statusCode: 200,
          body:
              '{"data":{"privacy_settings":{"default_post_visibility":"$audience"}}}',
        );
      }
      return empty;
    });
    await _pumpAirmiusWidget(
      tester,
      _widgetTestContainer(transport: transport),
      const FeedCenterScreen(),
    );
    await tester.pumpAndSettle();
    await tap(tester, 'Was gibt es Neues?');
    final audience = find.byType(DropdownButtonFormField<String>).first;
    expect(tester.state<FormFieldState<String>>(audience).value, 'private');
    await tester.enterText(find.byType(EditableText).first, 'Privater Entwurf');
    await tester.pumpAndSettle();
    await tap(tester, 'Abbrechen');
    await tap(tester, 'Was gibt es Neues?');
    expect(settings, 2);
    expect(find.text('Privater Entwurf'), findsNothing);
    expect(
      tester
          .widget<EditableText>(find.byType(EditableText).first)
          .controller
          .text,
      isEmpty,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('Module 01 blog retries empty detail and list errors', (
    tester,
  ) async {
    _setTestViewport(tester, const Size(390, 1200));
    final transport = _SequencedTransport(const [
      error,
      empty,
      AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":[{"title":"Testartikel","slug":"testartikel"}]}',
      ),
      error,
      AirmiusApiResponse(statusCode: 200, body: '{"data":{}}'),
      AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"title":"Testartikel","content_text":"Artikelinhalt"}}',
      ),
    ]);
    await _pumpAirmiusWidget(
      tester,
      _widgetTestContainer(transport: transport),
      const BlogMediaCenterScreen(),
    );
    await tester.pumpAndSettle();
    await tap(tester, 'Erneut versuchen');
    expect(
      find.text('Keine passenden veröffentlichten Artikel gefunden.'),
      findsOneWidget,
    );
    await tester.tap(find.byIcon(Icons.refresh_outlined));
    await tester.pumpAndSettle();
    await tap(tester, 'Lesen');
    await tap(tester, 'Erneut versuchen');
    await tap(tester, 'Erneut versuchen');
    expect(find.text('Artikelinhalt'), findsOneWidget);
    expect(
      transport.requests.skip(3).map((r) => r.path),
      List.filled(3, '/api/v1/public/blog/testartikel'),
    );
  });

  testWidgets(
    'Module 01 feed retains comments on failed next page and retries once',
    (tester) async {
      _setTestViewport(tester, const Size(390, 2200));
      final pages = <String>[];
      final transport = _CommunityTransport((request) async {
        if (request.path == '/api/v1/feed') {
          return const AirmiusApiResponse(
            statusCode: 200,
            body:
                '{"data":[{"id":8,"user_id":3,"content":"Sport","user":{"id":3,"name":"Mira"},"comments_count":7}]}',
          );
        }
        if (request.path != '/api/v1/posts/8/comments') return empty;
        final page = request.query['page']!;
        pages.add(page);
        if (pages.length == 2) return error;
        return AirmiusApiResponse(
          statusCode: 200,
          body: jsonEncode({
            'data': [
              for (final id in (page == '1' ? [7, 6, 5, 4, 3] : [3, 2, 2, 1]))
                {
                  'id': id,
                  'post_id': 8,
                  'content': 'Antwort $id',
                  'user': {'name': 'Mira'},
                },
            ],
            'meta': {'current_page': int.parse(page), 'last_page': 2},
          }),
        );
      });
      await _pumpAirmiusWidget(
        tester,
        _widgetTestContainer(transport: transport),
        const FeedCenterScreen(),
      );
      await tester.pumpAndSettle();
      await tap(tester, 'Kommentar');
      expect(find.text('Antwort 3'), findsNothing);
      await tap(tester, 'Weitere laden');
      expect(find.text('Antwort 7'), findsOneWidget);
      expect(
        find.text('Kommentare konnten nicht geladen werden.'),
        findsOneWidget,
      );
      await tap(tester, 'Erneut versuchen');
      expect(pages, ['1', '2', '2']);
      for (var id = 1; id <= 7; id++) {
        expect(find.text('Antwort $id'), findsOneWidget);
      }
      expect(find.text('Weitere laden'), findsNothing);
    },
  );
  testWidgets('Module 01 delayed comments stay with their post after refresh', (
    tester,
  ) async {
    _setTestViewport(tester, const Size(390, 1000));
    final delayed = Completer<AirmiusApiResponse>();
    var post = 7;
    final transport = _CommunityTransport((request) async {
      if (request.path == '/api/v1/feed') {
        return AirmiusApiResponse(
          statusCode: 200,
          body:
              '{"data":[{"id":$post,"content":"Sport $post","user":{"id":3,"name":"Mira"}}]}',
        );
      }
      if (request.path == '/api/v1/posts/7/comments') return delayed.future;
      return empty;
    });
    await _pumpAirmiusWidget(
      tester,
      _widgetTestContainer(transport: transport),
      const FeedCenterScreen(),
    );
    await tester.pumpAndSettle();
    await tap(tester, 'Kommentar');
    post = 8;
    await tester.drag(find.byType(RefreshIndicator), const Offset(0, 1300));
    await tester.pumpAndSettle();
    await tap(tester, 'Kommentar');
    expect(find.text('Noch keine Kommentare.'), findsOneWidget);
    delayed.complete(
      const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":[{"id":99,"post_id":7,"content":"Alter Beitrag"}]}',
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Alter Beitrag'), findsNothing);
    expect(find.text('Noch keine Kommentare.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Module 01 late article cannot replace the next blog detail', (
    tester,
  ) async {
    _setTestViewport(tester, const Size(390, 1400));
    final delayed = Completer<AirmiusApiResponse>();
    final transport = _CommunityTransport((request) async {
      if (request.path.endsWith('/alpha')) return delayed.future;
      if (request.path.endsWith('/beta')) {
        return const AirmiusApiResponse(
          statusCode: 200,
          body: '{"data":{"title":"Beta","content_text":"Zweiter Text"}}',
        );
      }
      return const AirmiusApiResponse(
        statusCode: 200,
        body:
            '{"data":[{"title":"Alpha","slug":"alpha"},{"title":"Beta","slug":"beta"}]}',
      );
    });
    await _pumpAirmiusWidget(
      tester,
      _widgetTestContainer(transport: transport),
      const BlogMediaCenterScreen(),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Alpha'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tap(tester, 'Beta');
    delayed.complete(
      const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"title":"Alpha","content_text":"Erster Text"}}',
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Erster Text'), findsNothing);
    expect(find.text('Zweiter Text'), findsOneWidget);
  });
  testWidgets('Module 01 feed pagination keeps the open comment section', (
    tester,
  ) async {
    _setTestViewport(tester, const Size(390, 1800));
    final transport = _CommunityTransport((request) async {
      if (request.path != '/api/v1/feed') return empty;
      final page = int.parse(request.query['page'] ?? '1');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            for (final id in (page == 1 ? [1] : [1, 2, 2]))
              {
                'id': id,
                'content': 'Eintrag $id',
                'user': {'id': 3, 'name': 'Mira'},
              },
          ],
          'meta': {'current_page': page, 'last_page': 2},
        }),
      );
    });
    await _pumpAirmiusWidget(
      tester,
      _widgetTestContainer(transport: transport),
      const FeedCenterScreen(),
    );
    await tester.pumpAndSettle();
    await tap(tester, 'Kommentar');
    expect(find.text('Noch keine Kommentare.'), findsOneWidget);
    await tap(tester, 'Weitere Beiträge laden');
    expect(find.text('Kommentar'), findsNWidgets(2));
    expect(find.text('Noch keine Kommentare.'), findsOneWidget);
  });
}
