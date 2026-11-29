import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_models.dart';

void main() {
  test(
    'pending incoming request exposes decisions but not message composer',
    () {
      final request = AirmiusConversation.fromJson({
        'id': 1,
        'type': 'direct',
        'request_status': 'pending',
        'can_respond_to_request': true,
        'can_send_messages': false,
      });
      expect(request.isMessageRequest, isTrue);
      expect(request.canRespondToRequest, isTrue);
      expect(request.canSendMessages, isFalse);
    },
  );

  test(
    'outgoing intro, declined request and accepted chat use server permissions',
    () {
      for (final status in ['pending', 'declined', 'accepted']) {
        final chat = AirmiusConversation.fromJson({
          'id': 1,
          'type': 'direct',
          'request_status': status,
          'can_respond_to_request': false,
          'can_send_messages': status != 'declined',
        });
        expect(chat.isMessageRequest, status != 'accepted');
        expect(chat.canRespondToRequest, isFalse);
        expect(chat.canSendMessages, status != 'declined');
      }
    },
  );
}
