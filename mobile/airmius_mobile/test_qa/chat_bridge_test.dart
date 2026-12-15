import 'package:airmius/core/airmius_api_models.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test(
    'Web request, app acceptance, mute and read on the same account',
    () async {
      await withTestAthlete((api, phase, id, _) async {
        final pending = phase == 'start';
        final inbox = await api.conversations(
          requests: pending,
          inboxFilter: pending ? 'requests' : 'unread',
        );
        expect(inbox['meta']['filter_counts']['all'], pending ? 0 : 1);
        expect(inbox['meta']['filter_counts']['requests'], pending ? 1 : 0);
        expect(inbox['meta']['filter_counts']['unread'], pending ? 0 : 1);
        final row = (inbox['data'] as List).single as JsonMap;
        final chat = AirmiusConversation.fromJson(row);
        final latest = row['latest_message'] as JsonMap;
        expect(chat.lastMessage, pending ? 'Request $id' : 'Muted $id');
        expect(chat.canRespondToRequest, pending);
        expect(chat.isMessageRequest, pending);
        expect(inbox['meta']['request_count'], pending ? 1 : 0);
        expect(inbox['meta']['unread_count'], pending ? 0 : 1);
        expect(chat.unreadCount, pending ? 0 : 1);
        expect(chat.isMuted, !pending);
        if (pending) {
          expect((await api.conversations(requests: false))['data'], isEmpty);
          final alerts = await api.notifications(unreadOnly: true);
          expect(
            (alerts['data'] as List).where((n) => n['type'] == 'chat.request'),
            hasLength(1),
          );
          await api.respondToMessageRequest(chat.id, 'accepted');
        } else {
          final alerts = await api.notifications(unreadOnly: true);
          expect(
            (alerts['data'] as List).where((n) => n['type'] == 'chat.message'),
            isEmpty,
          );
        }

        final read = await api.markConversationRead(
          chat.id,
          throughMessageId: latest['id'] as int,
        );
        expect(read['data']['read_count'], 1);
        final muted = await api.muteConversation(chat.id, pending ? 60 : 0);
        expect(
          AirmiusConversation.fromJson(muted['data'] as JsonMap).isMuted,
          pending,
        );
        if (pending) {
          await api.sendConversationMessage(chat.id, 'Reply $id');
        }
        final after = await api.conversations(requests: false);
        expect(after['meta']['unread_count'], 0);
        expect(after['meta']['request_count'], 0);
        final refreshed = AirmiusConversation.fromJson(
          (after['data'] as List).single as JsonMap,
        );
        expect(refreshed.canSendMessages, isTrue);
        expect(refreshed.unreadCount, 0);
        expect(refreshed.isMuted, pending);
      });
    },
  );
}
