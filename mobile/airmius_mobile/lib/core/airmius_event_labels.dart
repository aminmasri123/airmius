import 'package:flutter/widgets.dart';

import 'airmius_l10n.dart';

String eventTypeLabel(BuildContext context, String value) {
  final translated = AirmiusScope.of(context).t('events.type.$value');
  return translated == 'events.type.$value' ? value : translated;
}

String eventVisibilityLabel(BuildContext context, String value) {
  final translated = AirmiusScope.of(context).t('events.visibility.$value');
  return translated == 'events.visibility.$value' ? value : translated;
}

String eventStatusLabel(BuildContext context, String value) {
  final scope = AirmiusScope.of(context);
  return switch (value) {
    'scheduled' || 'planned' => scope.t('trainingHub.status.planned'),
    'completed' => scope.t('trainingHub.status.completed'),
    'cancelled' => scope.t('events.cancelledFilter'),
    _ => value,
  };
}
