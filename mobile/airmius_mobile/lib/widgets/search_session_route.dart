import 'package:flutter/material.dart';

import '../core/airmius_services_scope.dart';

/// Keep search details and dialogs tied to the session that opened them, even
/// when a permissions refresh keeps the same token and the same navigator.
Future<T?> pushSearchRoute<T>(BuildContext context, Route<T> route) async {
  final auth = AirmiusServicesScope.of(context).authState;
  final session = auth.session;
  final navigator = Navigator.of(context, rootNavigator: route is DialogRoute);
  void closeOnChange() {
    if (!identical(auth.session, session) &&
        navigator.mounted &&
        route.isActive) {
      navigator.removeRoute(route);
    }
  }

  auth.addListener(closeOnChange);
  try {
    return await navigator.push(route);
  } finally {
    auth.removeListener(closeOnChange);
  }
}
