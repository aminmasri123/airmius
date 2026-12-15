import 'package:flutter/material.dart';

import '../core/airmius_auth_state.dart';
import '../core/airmius_l10n.dart';

Future<bool?> showPrivacyWithdrawDialog(
  BuildContext context, {
  AirmiusAuthState? auth,
}) async {
  final t = AirmiusScope.of(context).t;
  final navigator = Navigator.of(context, rootNavigator: true);
  final session = auth?.session;
  final route = DialogRoute<bool>(
    context: context,
    builder: (context) => AlertDialog(
      scrollable: true,
      title: Text(t('privacy.withdrawTitle')),
      content: Text(t('privacy.withdrawConfirm')),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: Text(t('cancel')),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, true),
          child: Text(t('privacy.withdraw')),
        ),
      ],
    ),
  );
  void cancelOnSessionChange() {
    if (!identical(auth?.session, session) && route.isActive) {
      navigator.removeRoute(route);
    }
  }

  auth?.addListener(cancelOnSessionChange);
  try {
    return await navigator.push(route);
  } finally {
    auth?.removeListener(cancelOnSessionChange);
  }
}
