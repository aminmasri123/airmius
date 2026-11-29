import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_chat_visibility.dart';

void main() {
  test('read receipts require visible accepted chat at latest message', () {
    for (final resumed in [false, true]) {
      for (final current in [false, true]) {
        for (final latest in [false, true]) {
          for (final pending in [false, true]) {
            expect(
              canReadChat(
                appResumed: resumed,
                routeCurrent: current,
                atLatest: latest,
                requestPending: pending,
              ),
              resumed && current && latest && !pending,
            );
          }
        }
      }
    }
  });
  test('muted chat uses mute time until expiry, then latest message time', () {
    final now = DateTime.parse('2026-11-29T22:30:00Z');
    AirmiusConversation chat(int id, String time, {bool muted = false}) =>
        AirmiusConversation.fromJson({
          'id': id,
          'latest_message': {'created_at': '2026-11-29T${time}Z'},
          if (muted) 'muted_until': '2026-11-29T23:00:00Z',
          if (muted) 'mute_sort_at': '2026-11-29T21:00:00Z',
        });
    final chats = [
      chat(2, '22:00:00', muted: true),
      chat(1, '22:15:00'),
      chat(3, '21:10:00'),
    ];
    chats.sort((a, b) => b.sortTimeAt(now).compareTo(a.sortTimeAt(now)));
    expect(chats.map((c) => c.id), [1, 3, 2]);
    expect(chats.last.isMutedAt(now), isTrue);
    final expired = DateTime.parse('2026-11-29T23:00:00Z');
    expect(chats.last.isMutedAt(expired), isFalse);
    chats.sort(
      (a, b) => b.sortTimeAt(expired).compareTo(a.sortTimeAt(expired)),
    );
    expect(chats.map((c) => c.id), [1, 2, 3]);
  });

  test('global unread count is not limited to the loaded page', () {
    final page = AirmiusPage<AirmiusConversation>.fromJson({
      'data': [
        {'id': 1, 'unread_messages_count': 2},
      ],
      'meta': {'current_page': 1, 'last_page': 3, 'unread_count': 17},
    }, AirmiusConversation.fromJson);
    expect(page.unreadCount, 17);
    expect(page.items.single.unreadCount, 2);
  });

  test('one group reader does not mark the outgoing message read by all', () {
    final json = <String, dynamic>{
      'id': 1,
      'mine': true,
      'status': 'sent',
      'delivery_status': 'delivered',
      'receipts': [
        {'read_at': '2026-11-29T22:00:00Z'},
        {'read_at': null},
      ],
    };
    expect(AirmiusMessage.fromJson(json).read, isFalse);
    expect(AirmiusMessage.fromJson(json).status, 'delivered');
    json['delivery_status'] = 'read';
    expect(AirmiusMessage.fromJson(json).read, isTrue);
  });
}
