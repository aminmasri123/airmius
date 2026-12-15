import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

class AdminCommerceLocationsScreen extends StatelessWidget {
  const AdminCommerceLocationsScreen({super.key, required this.warehouses});
  final bool warehouses;

  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    return ListenableBuilder(
      listenable: services.authState,
      builder: (context, _) {
        final session = services.authState.session;
        if (session == null ||
            session.user?.can('subscriptions.manage') != true) {
          return Scaffold(
            appBar: AppBar(),
            body: Center(child: Text(_label(context, 'denied'))),
          );
        }
        return KeyedSubtree(
          key: ObjectKey(session),
          child: _Locations(
            key: ValueKey(warehouses),
            warehouses: warehouses,
            client: services.clientForSession(session),
          ),
        );
      },
    );
  }
}

class _Locations extends StatefulWidget {
  const _Locations({
    required super.key,
    required this.warehouses,
    required this.client,
  });
  final bool warehouses;
  final AirmiusApiClient client;
  @override
  State<_Locations> createState() => _LocationsState();
}

class _LocationsState extends State<_Locations> {
  final _search = TextEditingController();
  late Future<AirmiusJson> _future;
  String _applied = '';
  bool _busy = false;
  AirmiusJson? _form;
  bool _profile = false;
  String? _error;
  String? _success;
  int _page = 1;

  String t(String key) => _label(context, key);
  String get _section => widget.warehouses ? 'warehouses' : 'provider';

  @override
  void initState() {
    super.initState();
    _future = _load(1);
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<AirmiusJson> _load(int page) async {
    final response = await widget.client.adminCommerceLocations(
      query: {
        'section': _section,
        'page': '$page',
        if (_applied.isNotEmpty) 'q': _applied,
      },
    );
    return response['data'] as AirmiusJson;
  }

  void _reload(int page, {bool apply = false, String? success}) {
    if (_busy) return;
    if (apply) _applied = _search.text.trim();
    setState(() {
      _error = null;
      _success = success;
      _future = _load(page)..ignore();
    });
  }

  String _message(Object? error) {
    if (error is AirmiusApiException) {
      if (error.statusCode == 403 &&
          (error.path.endsWith('/seller/provider-profile') ||
              error.path.endsWith('/seller/provider-locations'))) {
        return error.userMessage;
      }
      if (error.statusCode == 401 || error.statusCode == 403) {
        return t('denied');
      }
      if (error.statusCode == 422) return error.userMessage;
    }
    return t('error');
  }

  void _edit(AirmiusJson? item, {bool profile = false}) {
    if (_busy) return;
    setState(() {
      _error = null;
      _profile = profile;
      _form =
          item == null
                ? {
                    'type': 'pickup',
                    'country': 'DE',
                    'pickup_enabled': true,
                    'returns_enabled': false,
                    'is_public': true,
                  }
                : {...item}
            ..remove('status');
    });
  }

  void _cancel() {
    if (!_busy) {
      setState(() {
        _form = null;
        _error = null;
      });
    }
  }

  Future<void> _delete(AirmiusJson item) async {
    if (_busy) return;
    final confirm = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(t('deleteConfirm')),
        content: Text(item['name']),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog),
            child: Text(t('cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: Text(t('delete')),
          ),
        ],
      ),
    );
    if (!mounted || confirm != true || _busy) return;
    await _write(deleteId: item['id'] as int);
  }

  Future<void> _write({int? deleteId}) async {
    if (_busy) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    final client = widget.client;
    final body = <String, dynamic>{...?_form};
    final id = body.remove('id') as int?;
    final creating = deleteId == null && !_profile && id == null;
    try {
      if (deleteId != null) {
        await client.deleteCommerceProviderLocation(deleteId);
      } else if (_profile) {
        await client.updateCommerceProviderProfile(body);
      } else if (id == null) {
        await client.createCommerceProviderLocation(body);
      } else {
        await client.updateCommerceProviderLocation(id, body);
      }
    } catch (error) {
      if (!mounted) return;
      final denied =
          error is AirmiusApiException && [401, 403].contains(error.statusCode);
      setState(() {
        _busy = false;
        if (denied) {
          _form = null;
          _future = Future<AirmiusJson>.error(error)..ignore();
        } else {
          _error = _message(error);
        }
      });
      return;
    }
    if (!mounted) return;
    _busy = false;
    _form = null;
    if (creating) _search.text = body['name'] as String;
    _reload(
      creating ? 1 : _page,
      apply: creating,
      success: deleteId == null ? 'saved' : 'deleted',
    );
  }

  @override
  Widget build(BuildContext context) {
    final form = _form;
    final title = form == null
        ? _section
        : _profile
        ? 'profile'
        : form['id'] == null
        ? 'add'
        : 'edit';
    return PopScope(
      canPop: form == null,
      onPopInvokedWithResult: (popped, _) {
        if (!popped) _cancel();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(t(title)),
          leading: form != null ? BackButton(onPressed: _cancel) : null,
          actions: [
            if (form == null)
              IconButton(
                onPressed: _busy ? null : () => _reload(_page),
                tooltip: t('retry'),
                icon: const Icon(Icons.refresh),
              ),
          ],
        ),
        body: SafeArea(
          child: Align(
            alignment: Alignment.topCenter,
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 720),
              child: form == null ? _list() : _editor(form),
            ),
          ),
        ),
      ),
    );
  }

  Widget _failure(String message) => Semantics(
    liveRegion: true,
    child: Text(
      message,
      style: TextStyle(color: Theme.of(context).colorScheme.error),
    ),
  );

  Widget _list() => FutureBuilder<AirmiusJson>(
    future: _future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError &&
          snapshot.error is AirmiusApiException &&
          [
            401,
            403,
          ].contains((snapshot.error as AirmiusApiException).statusCode)) {
        return Center(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: _failure(_message(snapshot.error)),
          ),
        );
      }
      final data = snapshot.data;
      final pagination = data?['pagination'] as AirmiusJson?;
      final items = (data?['items'] as List? ?? const []).cast<AirmiusJson>();
      final page = pagination?['current_page'] as int? ?? 1;
      final last = pagination?['last_page'] as int? ?? 1;
      _page = page;
      return ListView(
        key: PageStorageKey('commerce-$_section-$_applied-$page'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_busy) const LinearProgressIndicator(),
          if (_success != null)
            Semantics(liveRegion: true, child: Text(t(_success!))),
          if (!widget.warehouses && data != null) ...[
            Card(
              child: ListTile(
                title: Text(data['profile']['display_name']),
                subtitle: Text(t(data['profile']['status'])),
                trailing: const Icon(Icons.chevron_right),
                onTap: _busy
                    ? null
                    : () => _edit(data['profile'], profile: true),
                leading: Icon(
                  Icons.storefront_outlined,
                  semanticLabel: t('profile'),
                ),
              ),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                OutlinedButton(
                  onPressed: _busy
                      ? null
                      : () => _edit(data['profile'], profile: true),
                  child: Text(t('profile')),
                ),
                FilledButton.icon(
                  onPressed: _busy ? null : () => _edit(null),
                  icon: const Icon(Icons.add),
                  label: Text(t('add')),
                ),
              ],
            ),
            const SizedBox(height: 16),
          ],
          TextField(
            controller: _search,
            enabled: !_busy,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _reload(1, apply: true),
            decoration: InputDecoration(
              labelText: t('search'),
              border: const OutlineInputBorder(),
              suffixIcon: IconButton(
                tooltip: t('apply'),
                onPressed: () => _reload(1, apply: true),
                icon: const Icon(Icons.search),
              ),
            ),
          ),
          if (_applied.isNotEmpty)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                onPressed: _busy
                    ? null
                    : () {
                        _search.clear();
                        _reload(1, apply: true);
                      },
                child: Text(t('reset')),
              ),
            ),
          if (snapshot.hasError) _failure(_message(snapshot.error)),
          if (_error != null) _failure(_error!),
          if (pagination != null)
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                IconButton(
                  tooltip: t('previous'),
                  onPressed: _busy || page <= 1
                      ? null
                      : () => _reload(page - 1),
                  icon: const Icon(Icons.chevron_left),
                ),
                Flexible(child: Text('$page / $last · ${pagination['total']}')),
                IconButton(
                  tooltip: t('next'),
                  onPressed: _busy || page >= last
                      ? null
                      : () => _reload(page + 1),
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
          if (items.isEmpty && !snapshot.hasError)
            Center(child: Text(t('empty'))),
          for (final item in items) _card(item),
        ],
      );
    },
  );

  Widget _card(AirmiusJson item) {
    final address = [
      item['street'],
      item['house_number'],
      item['postal_code'],
      item['city'],
      item['country_code'] ?? item['country'],
    ].whereType<String>().where((s) => s.isNotEmpty).join(' ');
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(item['name'], style: Theme.of(context).textTheme.titleMedium),
            Text(address),
            if (widget.warehouses)
              Text(
                "${t('stock')} · ${item['active_inventories_count']} / ${item['inventories_count']}",
              )
            else ...[
              Text(
                [
                  t(item['type']),
                  for (final flag in _locationFlags)
                    if (item[flag] == true) t(flag),
                ].join(' · '),
              ),
              if (item['opening_hours'] != null) Text(item['opening_hours']),
              Wrap(
                spacing: 6,
                children: [
                  OutlinedButton(
                    onPressed: _busy ? null : () => _edit(item),
                    child: Text(t('edit')),
                  ),
                  TextButton(
                    onPressed: _busy ? null : () => _delete(item),
                    child: Text(t('delete')),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  static const _locationFlags = [
    'is_public',
    'pickup_enabled',
    'returns_enabled',
  ];
  static const _profileFlags = [
    'show_public_address',
    'show_support_email',
    'show_phone',
  ];
  static const _profileFields = [
    'display_name',
    'provider_type',
    'legal_name',
    'support_email',
    'phone',
    'website',
    'logo_url',
    'public_description',
    'legal_country',
    'legal_state',
    'legal_postal_code',
    'legal_city',
    'legal_street',
    'legal_house_number',
  ];
  static const _locationFields = [
    'name',
    'type',
    'country',
    'postal_code',
    'city',
    'street',
    'house_number',
    'opening_hours',
    'note',
    'image_url',
    'phone',
    'email',
  ];

  Widget _editor(AirmiusJson form) => SingleChildScrollView(
    padding: const EdgeInsets.all(16),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final field in _profile ? _profileFields : _locationFields)
          Padding(
            padding: const EdgeInsets.only(bottom: 14),
            child: _input(form, field),
          ),
        if (!_profile) Text(t('visibility')),
        for (final flag in _profile ? _profileFlags : _locationFlags)
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(t(flag)),
            value: form[flag] == true,
            onChanged: _busy
                ? null
                : (value) => setState(() => form[flag] = value == true),
          ),
        if (_error != null) _failure(_error!),
        if (_busy) const LinearProgressIndicator(),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            FilledButton(
              onPressed: _busy ? null : () => _write(),
              child: Text(t('save')),
            ),
            TextButton(
              onPressed: _busy ? null : _cancel,
              child: Text(t('cancel')),
            ),
          ],
        ),
      ],
    ),
  );

  Widget _input(AirmiusJson form, String field) {
    final label = field.startsWith('legal_') && field != 'legal_name'
        ? field.substring(6)
        : field;
    final required = [
      'name',
      'display_name',
      'country',
      'legal_country',
    ].contains(field);
    final decoration = InputDecoration(
      labelText: t(label) + (required ? ' *' : ''),
      border: const OutlineInputBorder(),
    );
    if (field == 'type' || field == 'provider_type') {
      final values = _profile
          ? const ['private', 'business', 'club']
          : const ['pickup', 'boutique', 'branch', 'warehouse', 'partner'];
      return DropdownButtonFormField<String>(
        isExpanded: true,
        decoration: decoration,
        initialValue: form[field],
        items: [
          for (final value in values)
            DropdownMenuItem(value: value, child: Text(t(value))),
        ],
        onChanged: _busy ? null : (value) => form[field] = value,
      );
    }
    return TextFormField(
      key: ValueKey('commerce-$field'),
      initialValue: form[field],
      decoration: decoration,
      enabled: !_busy,
      maxLines: ['note', 'public_description', 'opening_hours'].contains(field)
          ? 3
          : 1,
      onChanged: (s) => form[field] = s,
    );
  }
}

// Language order matches AirmiusLanguage (de, en, fr, ar).
const _labels = {
  'warehouses': ['Lager', 'Warehouses', 'Entrepôts', 'المستودعات'],
  'provider': [
    'Verkäuferstandorte',
    'Seller locations',
    'Sites du vendeur',
    'مواقع البائع',
  ],
  'profile': [
    'Anbieterprofil',
    'Seller profile',
    'Profil du vendeur',
    'ملف البائع',
  ],
  'add': [
    'Standort hinzufügen',
    'Add location',
    'Ajouter un site',
    'إضافة موقع',
  ],
  'edit': ['Bearbeiten', 'Edit', 'Modifier', 'تعديل'],
  'delete': ['Löschen', 'Delete', 'Supprimer', 'حذف'],
  'deleteConfirm': [
    'Standort löschen?',
    'Delete location?',
    'Supprimer le site ?',
    'هل تريد حذف الموقع؟',
  ],
  'save': ['Speichern', 'Save', 'Enregistrer', 'حفظ'],
  'saved': ['Gespeichert', 'Saved', 'Enregistré', 'تم الحفظ'],
  'deleted': [
    'Standort gelöscht',
    'Location deleted',
    'Site supprimé',
    'تم حذف الموقع',
  ],
  'cancel': ['Abbrechen', 'Cancel', 'Annuler', 'إلغاء'],
  'search': [
    'Name, Ort oder Land',
    'Name, city or country',
    'Nom, ville ou pays',
    'الاسم أو المدينة أو البلد',
  ],
  'apply': ['Suchen', 'Search', 'Rechercher', 'بحث'],
  'reset': ['Zurücksetzen', 'Reset', 'Réinitialiser', 'إعادة ضبط'],
  'retry': ['Neu laden', 'Reload', 'Recharger', 'إعادة تحميل'],
  'error': [
    'Vorgang fehlgeschlagen.',
    'Request failed.',
    'Échec de la demande.',
    'تعذر إكمال العملية.',
  ],
  'denied': ['Kein Zugriff', 'Access denied', 'Accès refusé', 'الوصول مرفوض'],
  'empty': ['Keine Treffer', 'No results', 'Aucun résultat', 'لا توجد نتائج'],
  'previous': [
    'Vorherige Seite',
    'Previous page',
    'Page précédente',
    'الصفحة السابقة',
  ],
  'next': ['Nächste Seite', 'Next page', 'Page suivante', 'الصفحة التالية'],
  'stock': [
    'Aktive Bestände',
    'Active inventories',
    'Stocks actifs',
    'المخزونات النشطة',
  ],
  'active': ['Aktiv', 'Active', 'Actif', 'نشط'],
  'draft': ['Entwurf', 'Draft', 'Brouillon', 'مسودة'],
  'display_name': ['Anzeigename', 'Display name', 'Nom affiché', 'اسم العرض'],
  'provider_type': [
    'Anbietertyp',
    'Seller type',
    'Type de vendeur',
    'نوع البائع',
  ],
  'private': ['Privatperson', 'Individual', 'Particulier', 'فرد'],
  'business': ['Unternehmen', 'Business', 'Entreprise', 'شركة'],
  'club': ['Verein', 'Club', 'Club', 'نادٍ'],
  'legal_name': [
    'Rechtlicher Name',
    'Legal name',
    'Nom légal',
    'الاسم القانوني',
  ],
  'support_email': [
    'Support-E-Mail',
    'Support email',
    'E-mail du support',
    'بريد الدعم',
  ],
  'phone': ['Telefon', 'Phone', 'Téléphone', 'الهاتف'],
  'email': ['E-Mail', 'Email', 'E-mail', 'البريد الإلكتروني'],
  'website': ['Website', 'Website', 'Site web', 'الموقع الإلكتروني'],
  'logo_url': ['Logo-URL', 'Logo URL', 'URL du logo', 'رابط الشعار'],
  'public_description': [
    'Öffentliche Beschreibung',
    'Public description',
    'Description publique',
    'الوصف العام',
  ],
  'country': [
    'Land (2 Zeichen)',
    'Country (2 letters)',
    'Pays (2 lettres)',
    'البلد (حرفان)',
  ],
  'state': ['Region', 'Region', 'Région', 'المنطقة'],
  'city': ['Ort', 'City', 'Ville', 'المدينة'],
  'postal_code': [
    'Postleitzahl',
    'Postal code',
    'Code postal',
    'الرمز البريدي',
  ],
  'street': ['Straße', 'Street', 'Rue', 'الشارع'],
  'house_number': ['Hausnummer', 'House number', 'Numéro', 'رقم المبنى'],
  'show_public_address': [
    'Sitzadresse veröffentlichen',
    'Publish registered address',
    'Publier l’adresse du siège',
    'نشر عنوان المقر',
  ],
  'show_support_email': [
    'Support-E-Mail veröffentlichen',
    'Publish support email',
    'Publier l’e-mail du support',
    'نشر بريد الدعم',
  ],
  'show_phone': [
    'Telefon veröffentlichen',
    'Publish phone number',
    'Publier le numéro de téléphone',
    'نشر رقم الهاتف',
  ],
  'name': ['Name', 'Name', 'Nom', 'الاسم'],
  'type': ['Standorttyp', 'Location type', 'Type de site', 'نوع الموقع'],
  'pickup': ['Abholstation', 'Pickup point', 'Point de retrait', 'نقطة استلام'],
  'boutique': ['Boutique', 'Shop', 'Boutique', 'متجر'],
  'branch': ['Filiale', 'Branch', 'Succursale', 'فرع'],
  'warehouse': ['Lager', 'Warehouse', 'Entrepôt', 'مستودع'],
  'partner': [
    'Partnerstandort',
    'Partner location',
    'Site partenaire',
    'موقع شريك',
  ],
  'image_url': ['Bild-URL', 'Image URL', 'URL de l’image', 'رابط الصورة'],
  'opening_hours': [
    'Öffnungszeiten',
    'Opening hours',
    'Horaires',
    'ساعات العمل',
  ],
  'note': ['Hinweis', 'Note', 'Note', 'ملاحظة'],
  'pickup_enabled': ['Abholung', 'Pickup', 'Retrait', 'استلام'],
  'returns_enabled': ['Rückgabe', 'Returns', 'Retours', 'إرجاع'],
  'is_public': ['Öffentlich', 'Public', 'Public', 'عام'],
  'visibility': [
    'Öffentliche Standorte sind für Kunden sichtbar.',
    'Customers can see public locations.',
    'Les clients voient les sites publics.',
    'يمكن للعملاء رؤية المواقع العامة.',
  ],
};

String _label(BuildContext context, String key) =>
    _labels[key]?[AirmiusScope.of(context).language.index] ?? key;
