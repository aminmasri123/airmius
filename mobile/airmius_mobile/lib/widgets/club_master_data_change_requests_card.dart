import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_services_scope.dart';
import 'airmius_widgets.dart';

class ClubMasterDataChangeRequestsCard extends StatefulWidget {
  const ClubMasterDataChangeRequestsCard({
    super.key,
    required this.clubId,
    this.currentUserId,
    this.onApproved,
  });

  final int clubId;
  final int? currentUserId;
  final VoidCallback? onApproved;

  @override
  State<ClubMasterDataChangeRequestsCard> createState() =>
      _ClubMasterDataChangeRequestsCardState();
}

class _ClubMasterDataChangeRequestsCardState
    extends State<ClubMasterDataChangeRequestsCard> {
  static const List<MapEntry<String, String>> _sensitiveFields = [
    MapEntry('tax_number', 'Steuernummer'),
    MapEntry('tax_authority', 'Finanzamt / Steuerbehörde'),
    MapEntry('vat_id', 'Umsatzsteuer-ID'),
    MapEntry('registry_authority', 'Registerbehörde / Registergericht'),
    MapEntry('registry_number', 'Registernummer'),
    MapEntry('official_club_number', 'Offizielle Vereinsnummer'),
    MapEntry('sepa_account_holder', 'SEPA-Kontoinhaber'),
    MapEntry('sepa_iban', 'SEPA-IBAN'),
    MapEntry('sepa_bic', 'SEPA-BIC'),
  ];

  final _valueController = TextEditingController();
  final Map<int, TextEditingController> _noteControllers = {};

  String _selectedField = 'tax_number';
  bool _loading = true;
  bool _submitting = false;
  int? _decidingId;
  String? _error;
  String? _feedback;
  List<Map<String, dynamic>> _items = const [];
  bool _initialized = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_initialized) {
      _initialized = true;
      _load();
    }
  }

  @override
  void dispose() {
    _valueController.dispose();
    for (final controller in _noteControllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  AirmiusApiClient get _api {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  TextEditingController _noteControllerFor(int id) =>
      _noteControllers.putIfAbsent(id, TextEditingController.new);

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await _api.clubMasterDataChangeRequests(widget.clubId);
      final raw = response['data'];
      final list = raw is List
          ? raw
                .whereType<Map>()
                .map((e) => Map<String, dynamic>.from(e))
                .toList()
          : <Map<String, dynamic>>[];
      if (!mounted) return;
      setState(() => _items = list);
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submit() async {
    final value = _valueController.text.trim();
    if (value.isEmpty) {
      setState(() => _error = 'Bitte einen neuen Wert eingeben.');
      return;
    }
    setState(() {
      _submitting = true;
      _error = null;
      _feedback = null;
    });
    try {
      await _api.createClubMasterDataChangeRequest(widget.clubId, {
        _selectedField: value,
      });
      _valueController.clear();
      if (!mounted) return;
      setState(
        () => _feedback =
            'Änderungsantrag eingereicht. Ursprungsdaten bleiben bis zur Freigabe unverändert.',
      );
      await _load();
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Future<void> _decide(int requestId, {required bool approve}) async {
    setState(() {
      _decidingId = requestId;
      _error = null;
      _feedback = null;
    });
    try {
      final note = _noteControllerFor(requestId).text.trim();
      if (approve) {
        await _api.approveClubMasterDataChangeRequest(
          widget.clubId,
          requestId,
          reviewNote: note.isEmpty ? null : note,
        );
      } else {
        await _api.rejectClubMasterDataChangeRequest(
          widget.clubId,
          requestId,
          reviewNote: note.isEmpty ? null : note,
        );
      }
      _noteControllerFor(requestId).clear();
      if (!mounted) return;
      setState(
        () => _feedback = approve
            ? 'Antrag genehmigt. Die Änderung ist jetzt aktiv.'
            : 'Antrag abgelehnt. Ursprungsdaten bleiben unverändert.',
      );
      await _load();
      if (approve) widget.onApproved?.call();
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _decidingId = null);
    }
  }

  String _fieldLabel(String key) {
    for (final entry in _sensitiveFields) {
      if (entry.key == key) return entry.value;
    }
    return key;
  }

  String _statusLabel(String status) {
    switch (status) {
      case 'pending':
        return 'Offen (wartet auf Freigabe)';
      case 'approved':
        return 'Genehmigt';
      case 'rejected':
        return 'Abgelehnt';
      case 'conflict':
        return 'Konflikt';
      case 'applied':
        return 'Direkt angewendet';
      default:
        return status;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Expanded(child: Eyebrow('Stammdaten-Änderungsanträge')),
              IconButton(
                tooltip: 'Aktualisieren',
                onPressed: _loading ? null : _load,
                icon: const Icon(Icons.refresh, size: 20),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'Änderungen an sensiblen Register-, Steuer- und SEPA-Stammdaten werden erst nach Vieraugen-Freigabe aktiv.',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          if (_error != null) ...[
            const SizedBox(height: 10),
            Text(
              _error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ],
          if (_feedback != null) ...[
            const SizedBox(height: 10),
            Text(
              _feedback!,
              style: TextStyle(color: Theme.of(context).colorScheme.primary),
            ),
          ],
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            initialValue: _selectedField,
            decoration: const InputDecoration(labelText: 'Feld'),
            items: _sensitiveFields
                .map(
                  (entry) => DropdownMenuItem<String>(
                    value: entry.key,
                    child: Text(entry.value),
                  ),
                )
                .toList(),
            onChanged: (value) {
              if (value != null) setState(() => _selectedField = value);
            },
          ),
          const SizedBox(height: 10),
          AirmiusTextField(
            controller: _valueController,
            label: 'Neuer Wert',
            hint: 'Neuen Wert eingeben',
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: FilledButton(
              onPressed: _submitting ? null : _submit,
              child: Text(
                _submitting ? 'Wird gesendet...' : 'Änderungsantrag absenden',
              ),
            ),
          ),
          const SizedBox(height: 16),
          if (_loading)
            const Center(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 12),
                child: CircularProgressIndicator(),
              ),
            )
          else if (_items.isEmpty)
            Text(
              'Noch keine Stammdaten-Änderungsanträge vorhanden.',
              style: Theme.of(context).textTheme.bodySmall,
            )
          else
            for (final item in _items) ...[
              const Divider(height: 20),
              _buildRequestItem(context, item),
            ],
        ],
      ),
    );
  }

  Widget _buildRequestItem(BuildContext context, Map<String, dynamic> item) {
    final id = (item['id'] as num?)?.toInt() ?? 0;
    final status = (item['status'] ?? '').toString();
    final fields = (item['fields'] is List)
        ? (item['fields'] as List).map((f) => _fieldLabel('$f')).join(', ')
        : '';
    final requester = item['requester'] is Map
        ? Map<String, dynamic>.from(item['requester'] as Map)
        : null;
    final requesterId = (requester?['id'] as num?)?.toInt();
    final isOpen = status == 'pending' || status == 'conflict';
    final isOwn =
        widget.currentUserId != null &&
        requesterId != null &&
        widget.currentUserId == requesterId;
    final isDeciding = _decidingId == id;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          '#$id · ${_statusLabel(status)}',
          style: Theme.of(context).textTheme.titleSmall,
        ),
        if (fields.isNotEmpty) ...[
          const SizedBox(height: 4),
          Text('Felder: $fields', style: Theme.of(context).textTheme.bodySmall),
        ],
        if (requester?['name'] != null) ...[
          const SizedBox(height: 2),
          Text(
            'Antragsteller: ${requester!['name']}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
        if (item['review_note'] != null &&
            item['review_note'].toString().isNotEmpty) ...[
          const SizedBox(height: 4),
          Text(
            'Notiz: ${item['review_note']}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
        if (isOpen) ...[
          const SizedBox(height: 8),
          if (isOwn)
            Text(
              'Eigener Antrag: Eine zweite berechtigte Person muss entscheiden.',
              style: Theme.of(context).textTheme.bodySmall,
            )
          else ...[
            AirmiusTextField(
              controller: _noteControllerFor(id),
              label: 'Prüfnotiz (optional)',
              hint: 'Begründung oder Hinweis',
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: FilledButton(
                    onPressed: isDeciding
                        ? null
                        : () => _decide(id, approve: true),
                    child: Text(isDeciding ? '...' : 'Genehmigen'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton(
                    onPressed: isDeciding
                        ? null
                        : () => _decide(id, approve: false),
                    child: Text(isDeciding ? '...' : 'Ablehnen'),
                  ),
                ),
              ],
            ),
          ],
        ],
      ],
      ),
      ),
    );
  }
}
