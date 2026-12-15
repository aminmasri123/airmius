import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart' show NumberFormat;
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';

String invoiceMoney(BuildContext context, Object? amount, String currency) {
  final value = num.tryParse('$amount');
  if (value == null || !value.isFinite) return '–';
  final language = AirmiusScope.of(context).language;
  final format = NumberFormat.decimalPatternDigits(
    // intl's generic "ar" uses Latin digits. Match the web's Arabic
    // separators and digits for the numeric part without inferring currency.
    locale: language == AirmiusLanguage.ar
        ? 'ar_EG'
        : language.locale.languageCode,
    decimalDigits: 2,
  );
  return '${format.format(value)} $currency';
}

String invoiceStatusLabel(
  BuildContext context,
  String status,
  JsonMap details,
) {
  final scope = AirmiusScope.of(context);
  final key = status == 'open' && details['is_partially_paid'] == true
      ? 'partially_paid'
      : status;
  return switch (key) {
    'open' ||
    'paid' ||
    'pending' ||
    'failed' ||
    'overdue' ||
    'awaiting_transfer' => scope.t('backoffice.status.$key'),
    'cancelled' ||
    'refunded' ||
    'expired' ||
    'completed' ||
    'past_due' ||
    'payment_failed' => scope.t('subscriptions.status.$key'),
    _ =>
      _claimLabels[scope.language]?[key] ??
          details['status_label']?.toString() ??
          status,
  };
}

const _claimLabels = {
  AirmiusLanguage.de: {
    'partially_paid': 'Teilweise bezahlt',
    'waived': 'Erlassen',
    'awaiting_direct_debit': 'Wartet auf Lastschrift',
    'processing_online': 'Onlinezahlung wird verarbeitet',
  },
  AirmiusLanguage.en: {
    'partially_paid': 'Partially paid',
    'waived': 'Waived',
    'awaiting_direct_debit': 'Awaiting direct debit',
    'processing_online': 'Processing online payment',
  },
  AirmiusLanguage.fr: {
    'partially_paid': 'Partiellement payée',
    'waived': 'Remise de dette',
    'awaiting_direct_debit': 'En attente de prélèvement',
    'processing_online': 'Paiement en ligne en cours',
  },
  AirmiusLanguage.ar: {
    'partially_paid': 'مدفوعة جزئيًا',
    'waived': 'تم الإعفاء',
    'awaiting_direct_debit': 'بانتظار الخصم المباشر',
    'processing_online': 'جارٍ معالجة الدفع الإلكتروني',
  },
};

class BillingDetailScreen extends StatefulWidget {
  const BillingDetailScreen({
    super.key,
    required this.title,
    required this.body,
    required this.status,
    required this.amount,
    required this.icon,
    this.invoice,
    this.onRefreshed,
  });
  final String title;
  final String body;
  final String status;
  final String amount;
  final IconData icon;
  final AirmiusInvoice? invoice;
  final ValueChanged<AirmiusInvoice>? onRefreshed;
  @override
  State<BillingDetailScreen> createState() => _BillingDetailScreenState();
}

class _BillingDetailScreenState extends State<BillingDetailScreen> {
  bool _busy = false;
  bool _sending = false;
  bool _refreshing = false;
  bool _refreshFailed = false;
  AirmiusInvoice? _updated;
  AirmiusInvoice? get _invoice => _updated ?? widget.invoice;

  @override
  void didUpdateWidget(covariant BillingDetailScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.invoice != widget.invoice) {
      _updated = null;
      _refreshFailed = false;
      if (oldWidget.invoice?.id != widget.invoice?.id ||
          oldWidget.invoice?.kind != widget.invoice?.kind) {
        _message.clear();
        _feedback = null;
      }
    }
  }

  Future<void> _refresh() async {
    final current = _invoice;
    if (current == null || _refreshing) return;
    final services = AirmiusServicesScope.of(context);
    final session = services.authState.session;
    setState(() {
      _refreshing = true;
      _refreshFailed = false;
    });
    try {
      final result = await services
          .clientForSession(session)
          .invoice(current.id, kind: current.kind);
      if (!mounted ||
          current != _invoice ||
          services.authState.session != session) {
        return;
      }
      final data = result['data'] as JsonMap;
      final fresh = AirmiusInvoice.fromJson(data);
      if (fresh.id != current.id || data['kind'] != current.kind) {
        throw const FormatException('Unexpected invoice');
      }
      setState(() => _updated = fresh);
      widget.onRefreshed?.call(fresh);
    } catch (_) {
      if (mounted && current == _invoice) setState(() => _refreshFailed = true);
    } finally {
      if (mounted) setState(() => _refreshing = false);
    }
  }

  String? _feedback;
  bool _error = false;
  final _message = TextEditingController();
  String _text(String key) => AirmiusScope.of(context).t('memberBill.$key');
  @override
  void dispose() {
    _message.dispose();
    super.dispose();
  }

  String _date(dynamic raw) {
    final date = DateTime.tryParse('$raw');
    if (date == null) return '-';
    return '${date.day.toString().padLeft(2, '0')}.${date.month.toString().padLeft(2, '0')}.${date.year}';
  }

  Future<void> _download() async {
    final invoice = _invoice;
    if (invoice == null || _busy) return;
    setState(() {
      _busy = true;
      _feedback = null;
    });
    try {
      final services = AirmiusServicesScope.of(context);
      final uri = Uri.parse(services.environment.apiBaseUrl).resolve(
        '/api/v1/billing/invoices/${invoice.kind}/${invoice.id}/download',
      );
      final response = await http
          .get(
            uri,
            headers: {
              'Accept': 'application/pdf',
              if (services.authState.session != null)
                'Authorization': 'Bearer ${services.authState.session!.token}',
            },
          )
          .timeout(services.environment.requestTimeout);
      if (response.statusCode != 200 ||
          !(response.headers['content-type'] ?? '').contains(
            'application/pdf',
          )) {
        throw Exception('PDF download failed');
      }
      if (!mounted ||
          _invoice?.id != invoice.id ||
          _invoice?.kind != invoice.kind) {
        return;
      }
      final saved = await FilePicker.platform.saveFile(
        dialogTitle: _text('save'),
        fileName: 'invoice-${invoice.kind}-${invoice.id}.pdf',
        type: FileType.custom,
        allowedExtensions: ['pdf'],
        bytes: response.bodyBytes,
      );
      if (mounted && saved != null) {
        setState(() {
          _error = false;
          _feedback = _text('saved');
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = true;
          _feedback = _text('downloadFailed');
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _send() async {
    final invoice = _invoice;
    if (_sending || invoice == null) return;
    if (_message.text.trim().length < 5) {
      setState(() {
        _error = true;
        _feedback = _text('explain');
      });
      return;
    }
    setState(() => _sending = true);
    try {
      final services = AirmiusServicesScope.of(context);
      await services
          .clientForSession(services.authState.session)
          .invoiceQuestion(invoice.id, _message.text.trim());
      if (mounted &&
          invoice.id == _invoice?.id &&
          invoice.kind == _invoice?.kind) {
        _message.clear();
        setState(() {
          _error = false;
          _feedback = _text('sent');
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = true;
          _feedback = _text('sendFailed');
        });
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final invoice = _invoice;
    final details = invoice?.details ?? const <String, dynamic>{};
    final club = details['club'];
    final status = invoice?.status ?? widget.status;
    final isPaid = status.toLowerCase() == 'paid';
    final number = invoice != null && invoice.number.isNotEmpty
        ? invoice.number
        : widget.title;
    return Scaffold(
      appBar: AppBar(
        title: Text(number),
        actions: [
          if (invoice != null)
            IconButton(
              tooltip: _text('refresh'),
              onPressed: _refreshing ? null : _refresh,
              icon: _refreshing
                  ? const SizedBox.square(
                      dimension: 20,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.refresh),
            ),
        ],
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_refreshFailed)
              Semantics(liveRegion: true, child: Text(_text('refreshFailed'))),
            Text(
              invoice == null
                  ? widget.amount
                  : invoiceMoney(
                      context,
                      invoice.amountCents / 100,
                      invoice.currency,
                    ),
              style: Theme.of(context).textTheme.headlineMedium,
            ),
            const SizedBox(height: 8),
            Text(
              invoiceStatusLabel(context, status, details),
              style: TextStyle(
                color: Theme.of(context).brightness == Brightness.light
                    ? (isPaid
                          ? const Color(0xFF07633D)
                          : const Color(0xFF774400))
                    : (isPaid ? AirmiusColors.green : AirmiusColors.amber),
              ),
            ),
            const SizedBox(height: 20),
            if (club is JsonMap) _row(_text('club'), '${club['name'] ?? '-'}'),
            _row(_text('number'), number),
            if (details['title'] != null)
              _row(_text('title'), '${details['title']}'),
            _row(
              _text('issued'),
              _date(details['issued_at'] ?? details['created_at']),
            ),
            _row(_text('due'), _date(details['due_at'])),
            if (details['billing_period_start'] != null ||
                details['billing_period_end'] != null)
              _row(
                _text('period'),
                '${_date(details['billing_period_start'])} - ${_date(details['billing_period_end'])}',
              ),
            if (details['received_amount'] != null)
              _row(
                _text('received'),
                invoiceMoney(
                  context,
                  details['received_amount'],
                  invoice?.currency ?? 'EUR',
                ),
              ),
            if (details['outstanding_amount'] != null)
              _row(
                _text('outstanding'),
                invoiceMoney(
                  context,
                  details['outstanding_amount'],
                  invoice?.currency ?? 'EUR',
                ),
              ),
            const SizedBox(height: 20),
            AirmiusButton(
              label: _busy ? _text('downloading') : _text('download'),
              icon: Icons.download_outlined,
              onPressed: invoice == null || _busy ? null : _download,
            ),
            if (invoice?.kind == 'club_invoice') ...[
              const SizedBox(height: 24),
              Text(
                _text('contact'),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _message,
                minLines: 3,
                maxLines: 6,
                maxLength: 2000,
                decoration: InputDecoration(labelText: _text('message')),
              ),
              const SizedBox(height: 10),
              AirmiusButton(
                label: _text('send'),
                icon: Icons.send_outlined,
                secondary: true,
                onPressed: _sending ? null : _send,
              ),
            ],
            if (_feedback != null)
              Padding(
                padding: const EdgeInsets.only(top: 14),
                child: Text(
                  _feedback!,
                  style: TextStyle(
                    color: _error ? AirmiusColors.red : AirmiusColors.green,
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _row(String label, String value) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 8),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: TextStyle(color: airmiusMutedColor(context))),
        const SizedBox(height: 3),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w700)),
      ],
    ),
  );
}
