import 'package:flutter/material.dart';
import '../core/airmius_api_client.dart';

class ProductLogisticsScreen extends StatefulWidget {
  const ProductLogisticsScreen({
    super.key,
    required this.client,
    required this.productId,
    this.clubId,
  });
  final AirmiusApiClient client;
  final int productId;
  final int? clubId;
  @override
  State<ProductLogisticsScreen> createState() => _ProductLogisticsScreenState();
}

class _ProductLogisticsScreenState extends State<ProductLogisticsScreen> {
  final _form = GlobalKey<FormState>();
  List<Map<String, dynamic>> _rows = [],
      _rules = [],
      _warehouses = [],
      _variants = [];
  List<Map<String, dynamic>> _shipments = [];
  bool _loading = true, _saving = false;
  String? _error;
  String _title = '', _currency = 'EUR';
  List<Map<String, dynamic>> _maps(dynamic value) => (value as List? ?? [])
      .map((x) => Map<String, dynamic>.from(x as Map))
      .toList();
  List<String> _countries(dynamic value) => '$value'
      .split(RegExp(r'[,;\s]+'))
      .where((x) => x.isNotEmpty)
      .map((x) => x.toUpperCase())
      .toSet()
      .toList();
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await widget.client.commerceProductLogistics(
        widget.productId,
        clubId: widget.clubId,
      );
      final data = response['data'] as Map;
      final product = data['product'] as Map;
      if (!mounted) return;
      setState(() {
        _title = '${product['title']}';
        _currency = '${product['currency'] ?? 'EUR'}';
        _shipments = _maps(data['shipments']);
        _variants = _maps(product['variants']);
        _warehouses = _maps(data['warehouses']);
        _rows = _maps(product['inventories'])
            .where((r) => r['is_active'] == true)
            .map((r) {
              final w = r['warehouse'] as Map? ?? {};
              return {
                ...r,
                'warehouse_name': w['name'] ?? '',
                'warehouse_type': w['type'] ?? 'warehouse',
                'country_code': w['country_code'] ?? r['country_code'],
                'delivery':
                    (w['delivery_countries'] as List? ?? [r['country_code']])
                        .join(', '),
              };
            })
            .toList();
        _rules = _maps(product['shipping_rules'])
            .map((r) => {...r, 'delivery': (r['countries'] as List).join(', ')})
            .toList();
      });
    } on AirmiusApiException catch (e) {
      if (mounted) setState(() => _error = e.userMessage);
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Daten konnten nicht geladen werden.');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _ship(Map<String, dynamic> item) async {
    final carrier = TextEditingController(
      text: item['shipping_carrier'] as String? ?? '',
    );
    final tracking = TextEditingController(
      text: item['tracking_number'] as String? ?? '',
    );
    final url = TextEditingController(
      text: item['tracking_url'] as String? ?? '',
    );
    var status = 'shipped';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Manueller Versand'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: status,
                items: const [
                  DropdownMenuItem(
                    value: 'prepared',
                    child: Text('Vorbereitet'),
                  ),
                  DropdownMenuItem(value: 'shipped', child: Text('Versendet')),
                  DropdownMenuItem(
                    value: 'delivered',
                    child: Text('Zugestellt'),
                  ),
                ],
                onChanged: (value) => status = value!,
              ),
              TextField(
                controller: carrier,
                decoration: const InputDecoration(labelText: 'Paketdienst'),
              ),
              TextField(
                controller: tracking,
                decoration: const InputDecoration(labelText: 'Trackingnummer'),
              ),
              TextField(
                controller: url,
                decoration: const InputDecoration(
                  labelText: 'Tracking-Link (optional)',
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Abbrechen'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Speichern'),
          ),
        ],
      ),
    );
    final body = {
      'shipping_status': status,
      'shipping_carrier': carrier.text.trim(),
      'tracking_number': tracking.text.trim(),
      'tracking_url': url.text.trim(),
    };
    // Dispose after the dialog's closing transition has released its fields.
    Future<void>.delayed(const Duration(milliseconds: 400), () {
      carrier.dispose();
      tracking.dispose();
      url.dispose();
    });
    if (confirmed != true || !mounted) return;
    try {
      await widget.client.shipCommerceProductItem(
        widget.productId,
        item['id'] as int,
        body,
        clubId: widget.clubId,
      );
      if (mounted) {
        setState(() {
          item.addAll(body);
        });
      }
    } on AirmiusApiException catch (e) {
      if (mounted) setState(() => _error = e.userMessage);
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Versand konnte nicht gespeichert werden.');
      }
    }
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.client.saveCommerceProductLogistics(widget.productId, {
        'inventories': _rows
            .map(
              (r) => {
                ...r,
                'delivery_countries': _countries(r['delivery']),
                'stock_quantity': int.parse('${r['stock_quantity']}'),
                'lead_time_days': int.tryParse('${r['lead_time_days']}'),
              },
            )
            .toList(),
        'shipping_rules': _rules
            .map(
              (r) => {
                'name': r['name'],
                'countries': _countries(r['delivery']),
                'amount_cents': int.parse('${r['amount_cents']}'),
              },
            )
            .toList(),
      }, clubId: widget.clubId);
      if (mounted) Navigator.pop(context, true);
    } on AirmiusApiException catch (e) {
      if (mounted) setState(() => _error = e.userMessage);
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = 'Speichern fehlgeschlagen. Bitte erneut versuchen.',
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Widget _field(
    Map<String, dynamic> row,
    String key,
    String label, {
    bool number = false,
    bool country = false,
    bool countries = false,
  }) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextFormField(
      key: ValueKey(
        '${identityHashCode(row)}-$key-${row['commerce_warehouse_id']}',
      ),
      initialValue: '${row[key] ?? ''}',
      decoration: InputDecoration(labelText: label),
      keyboardType: number ? TextInputType.number : TextInputType.text,
      onChanged: (value) => row[key] = country ? value.toUpperCase() : value,
      validator: (value) {
        if (value == null || value.trim().isEmpty) return 'Bitte ausfüllen.';
        if (number && (int.tryParse(value) == null || int.parse(value) < 0)) {
          return 'Bitte eine ganze Zahl ab 0 eingeben.';
        }
        if (country && !RegExp(r'^[a-zA-Z]{2}$').hasMatch(value)) {
          return 'Ländercode mit zwei Buchstaben.';
        }
        if (countries &&
            _countries(value).any((c) => !RegExp(r'^[A-Z]{2}$').hasMatch(c))) {
          return 'Ländercodes z. B. DE, FR, AT.';
        }
        return null;
      },
    ),
  );
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Bestand und Versand')),
    body: _loading
        ? const Center(child: CircularProgressIndicator())
        : Form(
            key: _form,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text(_title, style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(height: 12),
                const Text(
                  'Ein gemeinsamer Bestand je Standort und Variante. Standortänderungen gelten für alle Artikel dort.',
                ),
                for (final row in _rows)
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(
                        children: [
                          DropdownButtonFormField<int>(
                            initialValue: row['commerce_warehouse_id'] as int?,
                            isExpanded: true,
                            decoration: const InputDecoration(
                              labelText: 'Vorhandener Standort',
                            ),
                            items: [
                              for (final w in _warehouses)
                                DropdownMenuItem(
                                  value: w['id'] as int,
                                  child: Text(
                                    '${w['name']} (${w['country_code']})',
                                  ),
                                ),
                            ],
                            onChanged: (id) {
                              final w = _warehouses.firstWhere(
                                (w) => w['id'] == id,
                              );
                              setState(
                                () => row.addAll({
                                  'commerce_warehouse_id': id,
                                  'warehouse_name': w['name'],
                                  'warehouse_type': w['type'],
                                  'country_code': w['country_code'],
                                  'delivery':
                                      (w['delivery_countries'] as List? ??
                                              [w['country_code']])
                                          .join(', '),
                                }),
                              );
                            },
                          ),
                          const SizedBox(height: 12),
                          _field(
                            row,
                            'warehouse_name',
                            'Name des Lagers / der Filiale',
                          ),
                          DropdownButtonFormField<String>(
                            initialValue:
                                row['warehouse_type'] as String? ?? 'warehouse',
                            decoration: const InputDecoration(
                              labelText: 'Standorttyp',
                            ),
                            items: const [
                              DropdownMenuItem(
                                value: 'warehouse',
                                child: Text('Lager'),
                              ),
                              DropdownMenuItem(
                                value: 'branch',
                                child: Text('Filiale'),
                              ),
                            ],
                            onChanged: (v) => row['warehouse_type'] = v,
                          ),
                          const SizedBox(height: 12),
                          _field(
                            row,
                            'country_code',
                            'Standortland (z. B. DE)',
                            country: true,
                          ),
                          _field(
                            row,
                            'delivery',
                            'Lieferländer (z. B. DE, FR)',
                            countries: true,
                          ),
                          if (_variants.isNotEmpty)
                            DropdownButtonFormField<String>(
                              initialValue:
                                  (row['variant_key'] as String? ?? '').isEmpty
                                  ? null
                                  : row['variant_key'] as String,
                              isExpanded: true,
                              decoration: const InputDecoration(
                                labelText: 'Variante',
                              ),
                              items: [
                                for (final v in _variants)
                                  DropdownMenuItem(
                                    value: '${v['key']}',
                                    child: Text(
                                      _maps(
                                        v['attributes'],
                                      ).map((a) => a['value']).join(' / '),
                                    ),
                                  ),
                              ],
                              onChanged: (v) => row['variant_key'] = v,
                              validator: (v) =>
                                  v == null ? 'Variante auswählen.' : null,
                            ),
                          const SizedBox(height: 12),
                          _field(
                            row,
                            'stock_quantity',
                            'Physischer Bestand',
                            number: true,
                          ),
                          Text('Reserviert: ${row['reserved_quantity'] ?? 0}'),
                          _field(
                            row,
                            'lead_time_days',
                            'Lieferzeit in Tagen',
                            number: true,
                          ),
                          TextButton(
                            onPressed: _saving
                                ? null
                                : () => setState(() => _rows.remove(row)),
                            child: const Text('Bestandszeile entfernen'),
                          ),
                        ],
                      ),
                    ),
                  ),
                OutlinedButton.icon(
                  onPressed: _saving
                      ? null
                      : () => setState(
                          () => _rows.add({
                            'warehouse_name': '',
                            'warehouse_type': 'warehouse',
                            'country_code': 'DE',
                            'delivery': 'DE',
                            'variant_key': '',
                            'stock_quantity': 0,
                            'lead_time_days': 2,
                          }),
                        ),
                  icon: const Icon(Icons.add),
                  label: const Text('Standort / Variante hinzufügen'),
                ),
                const SizedBox(height: 20),
                Text(
                  'Versandpreise ($_currency)',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const Text(
                  'Ländergruppen frei festlegen. Kleinere Gruppen haben Vorrang. Eigene Regeln erlauben nur die aufgeführten Länder. Ohne Regeln gelten Standardtarife. Preis pro Artikelposition, unabhängig von der Stückzahl.',
                ),
                for (final rule in _rules)
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(
                        children: [
                          _field(rule, 'name', 'Name (z. B. Europa)'),
                          _field(
                            rule,
                            'delivery',
                            'Länder (z. B. DE, FR, AT)',
                            countries: true,
                          ),
                          _field(
                            rule,
                            'amount_cents',
                            'Versandpreis in Cent',
                            number: true,
                          ),
                          TextButton(
                            onPressed: _saving
                                ? null
                                : () => setState(() => _rules.remove(rule)),
                            child: const Text('Regel entfernen'),
                          ),
                        ],
                      ),
                    ),
                  ),
                OutlinedButton(
                  onPressed: _saving
                      ? null
                      : () => setState(
                          () => _rules.add({
                            'name': '',
                            'delivery': '',
                            'amount_cents': 0,
                          }),
                        ),
                  child: const Text('Versandregel hinzufügen'),
                ),
                const SizedBox(height: 20),
                Text(
                  'Manueller Versand',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                for (final item in _shipments)
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Bestellung #${item['commerce_order_id']} · ${item['quantity']} × ${item['title']}',
                          ),
                          Text((item['recipient'] ?? '').toString()),
                          Text(
                            (item['shipping_address'] as Map? ?? {}).values
                                .where(
                                  (v) => v != null && v.toString().isNotEmpty,
                                )
                                .join(', '),
                          ),
                          Text(
                            '${item['shipping_status'] ?? 'open'} · ${item['tracking_number'] ?? ''}',
                          ),
                          TextButton(
                            onPressed: () => _ship(item),
                            child: const Text('Versand bearbeiten'),
                          ),
                        ],
                      ),
                    ),
                  ),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.all(12),
                    child: Text(
                      _error!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ),
                FilledButton(
                  onPressed: _saving ? null : _save,
                  child: Text(_saving ? 'Wird gespeichert …' : 'Speichern'),
                ),
              ],
            ),
          ),
  );
}
