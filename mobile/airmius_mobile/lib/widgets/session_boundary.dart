import 'package:flutter/material.dart';

import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

/// Keep private views and drafts bound to the session that opened them.
class SessionBoundary extends StatefulWidget {
  const SessionBoundary({super.key, required this.child});
  final Widget child;

  @override
  State<SessionBoundary> createState() => _SessionBoundaryState();
}

class _SessionBoundaryState extends State<SessionBoundary> {
  int? _actor;
  String? _token;
  bool _bound = false;
  bool _expired = false;

  @override
  Widget build(BuildContext context) {
    final auth = AirmiusServicesScope.of(context).authState;
    if (!_bound) {
      _actor = auth.user?.id;
      _token = auth.session?.token;
      _bound = true;
    }
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        if (_expired ||
            _token != auth.session?.token ||
            (_actor != null && _actor != auth.user?.id)) {
          _expired = true;
          return Scaffold(
            appBar: AppBar(),
            body: Center(
              child: Text(
                AirmiusScope.of(context).t('auth.error.sessionExpired'),
              ),
            ),
          );
        }
        _actor ??= auth.user?.id;
        return widget.child;
      },
    );
  }
}
