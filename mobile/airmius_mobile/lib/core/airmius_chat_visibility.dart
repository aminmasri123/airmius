/// A loaded conversation is not necessarily being read by the user.
bool canReadChat({
  required bool appResumed,
  required bool routeCurrent,
  required bool atLatest,
  required bool requestPending,
}) => appResumed && routeCurrent && atLatest && !requestPending;
