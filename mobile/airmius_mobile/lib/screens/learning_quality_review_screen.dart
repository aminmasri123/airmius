import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

bool canReviewLearningQuality(BuildContext context) {
  final user = AirmiusServicesScope.of(context).authState.user;
  return user != null && user.emailVerified && user.can('subscriptions.manage');
}

class LearningQualityReviewScreen extends StatefulWidget {
  const LearningQualityReviewScreen({super.key});

  @override
  State<LearningQualityReviewScreen> createState() =>
      _LearningQualityReviewScreenState();
}

class _LearningQualityReviewScreenState
    extends State<LearningQualityReviewScreen> {
  Future<AirmiusJson>? _future;
  String _query = '';
  int _page = 1;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (canReviewLearningQuality(context)) {
      _future ??= _client.learningQualityCourses();
    } else {
      _future = null;
    }
  }

  void _reload() => setState(() {
    _future = _client.learningQualityCourses(query: _query, page: _page);
  });

  Future<void> _review(AirmiusJson course) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => _QualityDialog(course: course, client: _client),
    );
    if (saved == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(qualityReviewText(context, 'saved'))),
      );
      _reload();
    }
  }

  @override
  Widget build(BuildContext context) {
    final allowed = canReviewLearningQuality(context);
    return Scaffold(
      appBar: AppBar(title: Text(qualityReviewText(context, 'title'))),
      body: !allowed
          ? Center(child: Text(qualityReviewText(context, 'denied')))
          : Column(
              children: [
                Padding(
                  padding: const EdgeInsets.all(16),
                  child: TextField(
                    maxLength: 120,
                    decoration: InputDecoration(
                      labelText: qualityReviewText(context, 'search'),
                      prefixIcon: const Icon(Icons.search),
                    ),
                    textInputAction: TextInputAction.search,
                    onSubmitted: (value) {
                      _query = value;
                      _page = 1;
                      _reload();
                    },
                  ),
                ),
                Expanded(
                  child: FutureBuilder<AirmiusJson>(
                    future: _future,
                    builder: (context, snapshot) {
                      if (snapshot.connectionState == ConnectionState.waiting) {
                        return const Center(child: CircularProgressIndicator());
                      }
                      if (snapshot.hasError) {
                        return Center(
                          child: SingleChildScrollView(
                            child: Column(
                              children: [
                                Text(_error(context, snapshot.error!)),
                                TextButton(
                                  onPressed: _reload,
                                  child: Text(
                                    qualityReviewText(context, 'retry'),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      }
                      final data = snapshot.data!;
                      final courses = (data['data'] as List)
                          .cast<Map<String, dynamic>>();
                      return Column(
                        children: [
                          Expanded(
                            child: courses.isEmpty
                                ? Center(
                                    child: Text(
                                      qualityReviewText(context, 'empty'),
                                    ),
                                  )
                                : ListView.builder(
                                    itemCount: courses.length,
                                    itemBuilder: (context, index) {
                                      final course = courses[index];
                                      final status =
                                          course['status'] as String?;
                                      return ListTile(
                                        title: Text(course['title'] as String),
                                        subtitle: Text(
                                          [
                                            if (course['tutor']?['name'] !=
                                                null)
                                              course['tutor']['name'] as String,
                                            if (status != null)
                                              '${qualityReviewText(context, 'publication')} · ${qualityReviewText(context, status)}',
                                            qualityReviewText(
                                              context,
                                              course['quality_status']
                                                      as String? ??
                                                  'pending',
                                            ),
                                            if (course['featured_at'] != null)
                                              qualityReviewText(
                                                context,
                                                'featured',
                                              ),
                                          ].join('\n'),
                                        ),
                                        trailing: const Icon(
                                          Icons.rate_review_outlined,
                                        ),
                                        onTap: () => _review(course),
                                      );
                                    },
                                  ),
                          ),
                          SafeArea(
                            top: false,
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                IconButton(
                                  tooltip: qualityReviewText(
                                    context,
                                    'previous',
                                  ),
                                  icon: const Icon(Icons.chevron_left),
                                  onPressed: _page > 1
                                      ? () {
                                          _page--;
                                          _reload();
                                        }
                                      : null,
                                ),
                                Text('$_page / ${data['last_page']}'),
                                IconButton(
                                  tooltip: qualityReviewText(context, 'next'),
                                  icon: const Icon(Icons.chevron_right),
                                  onPressed: data['next_page_url'] != null
                                      ? () {
                                          _page++;
                                          _reload();
                                        }
                                      : null,
                                ),
                              ],
                            ),
                          ),
                        ],
                      );
                    },
                  ),
                ),
              ],
            ),
    );
  }
}

const _statuses = ['pending', 'approved', 'changes_requested', 'rejected'];

String _error(BuildContext context, Object error) =>
    error is AirmiusApiException
    ? error.userMessage
    : qualityReviewText(context, 'error');

String qualityReviewText(BuildContext context, String key) {
  final language =
      context
          .dependOnInheritedWidgetOfExactType<AirmiusScope>()
          ?.language
          .name ??
      Localizations.localeOf(context).languageCode;
  return _reviewCopy[language]?[key] ?? _reviewCopy['en']![key] ?? '';
}

const _reviewCopy = {
  'de': {
    'title': 'Kursqualität prüfen',
    'search': 'Kurse suchen',
    'searchButton': 'Suchen',
    'empty': 'Keine Kurse gefunden',
    'review': 'Zur Prüfung',
    'draft': 'Entwurf',
    'published': 'Veröffentlicht',
    'archived': 'Archiviert',
    'pending': 'Ausstehend',
    'approved': 'Freigegeben',
    'changes_requested': 'Überarbeitung nötig',
    'rejected': 'Abgelehnt',
    'quality': 'Qualitätsstatus',
    'publication': 'Veröffentlichung',
    'note': 'Prüfnotiz',
    'featured': 'Hervorheben',
    'action': 'Prüfen',
    'cancel': 'Abbrechen',
    'save': 'Speichern',
    'saving': 'Wird gespeichert …',
    'saved': 'Qualitätsstatus gespeichert.',
    'previous': 'Vorherige Seite',
    'next': 'Nächste Seite',
    'retry': 'Erneut versuchen',
    'error': 'Anfrage fehlgeschlagen. Bitte erneut versuchen.',
    'denied': 'Kein Zugriff',
    'hint':
        'Die Entscheidung ändert die Veröffentlichung nicht. Die Kursleitung kann die Notiz lesen.',
  },
  'en': {
    'title': 'Course quality review',
    'search': 'Search courses',
    'searchButton': 'Search',
    'empty': 'No courses found',
    'review': 'In review',
    'draft': 'Draft',
    'published': 'Published',
    'archived': 'Archived',
    'pending': 'Pending',
    'approved': 'Approved',
    'changes_requested': 'Changes requested',
    'rejected': 'Rejected',
    'quality': 'Quality status',
    'publication': 'Publication',
    'note': 'Review note',
    'featured': 'Featured',
    'action': 'Review',
    'cancel': 'Cancel',
    'save': 'Save',
    'saving': 'Saving...',
    'saved': 'Course quality status saved.',
    'previous': 'Previous page',
    'next': 'Next page',
    'retry': 'Retry',
    'error': 'Could not complete the request. Please try again.',
    'denied': 'Access denied',
    'hint':
        'This decision does not change publication. The instructor can read the note.',
  },
  'fr': {
    'title': 'Évaluer la qualité des cours',
    'search': 'Rechercher des cours',
    'searchButton': 'Rechercher',
    'empty': 'Aucun cours trouvé',
    'review': 'En cours de vérification',
    'draft': 'Brouillon',
    'published': 'Publié',
    'archived': 'Archivé',
    'pending': 'En attente',
    'approved': 'Approuvé',
    'changes_requested': 'Modifications demandées',
    'rejected': 'Refusé',
    'quality': 'État de la qualité',
    'publication': 'Publication',
    'note': 'Note de vérification',
    'featured': 'Mettre en avant',
    'action': 'Vérifier',
    'cancel': 'Annuler',
    'save': 'Enregistrer',
    'saving': 'Enregistrement…',
    'saved': 'État de la qualité enregistré.',
    'previous': 'Page précédente',
    'next': 'Page suivante',
    'retry': 'Réessayer',
    'error': 'Échec de la demande. Veuillez réessayer.',
    'denied': 'Accès refusé',
    'hint':
        'La décision ne modifie pas la publication. Le responsable du cours peut lire la note.',
  },
  'ar': {
    'title': 'مراجعة جودة الدورات',
    'search': 'البحث عن الدورات',
    'searchButton': 'بحث',
    'empty': 'لم يتم العثور على دورات',
    'review': 'قيد المراجعة',
    'draft': 'مسودة',
    'published': 'منشور',
    'archived': 'مؤرشف',
    'pending': 'قيد الانتظار',
    'approved': 'تمت الموافقة',
    'changes_requested': 'مطلوب تعديلات',
    'rejected': 'مرفوض',
    'quality': 'حالة الجودة',
    'publication': 'النشر',
    'note': 'ملاحظة المراجعة',
    'featured': 'تمييز الدورة',
    'action': 'مراجعة',
    'cancel': 'إلغاء',
    'save': 'حفظ',
    'saving': 'جارٍ الحفظ…',
    'saved': 'تم حفظ حالة الجودة.',
    'previous': 'الصفحة السابقة',
    'next': 'الصفحة التالية',
    'retry': 'إعادة المحاولة',
    'error': 'تعذّر إكمال الطلب. حاول مرة أخرى.',
    'denied': 'الوصول مرفوض',
    'hint': 'لا يغيّر هذا القرار حالة النشر. يمكن للمدرّب قراءة الملاحظة.',
  },
};

class _QualityDialog extends StatefulWidget {
  const _QualityDialog({required this.course, required this.client});
  final AirmiusJson course;
  final AirmiusApiClient client;

  @override
  State<_QualityDialog> createState() => _QualityDialogState();
}

class _QualityDialogState extends State<_QualityDialog> {
  late final TextEditingController _note;
  late String _status;
  late bool _featured;
  bool _saving = false;
  String? _failure;

  @override
  void initState() {
    super.initState();
    _note = TextEditingController(
      text: widget.course['quality_note'] as String? ?? '',
    );
    _status = widget.course['quality_status'] as String? ?? 'pending';
    _featured = widget.course['featured_at'] != null;
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _failure = null;
    });
    try {
      await widget.client
          .updateLearningCourseQuality(widget.course['id'] as int, {
            'quality_status': _status,
            'quality_note': _note.text,
            'featured': _featured,
          });
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) {
        setState(() {
          _failure = _error(context, error);
          _saving = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: !_saving,
    child: AlertDialog(
      title: Text(
        widget.course['title'] as String,
        maxLines: 3,
        overflow: TextOverflow.ellipsis,
      ),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (widget.course['description'] != null)
                Text(widget.course['description'] as String),
              if (widget.course['status'] != null)
                Text(
                  '${qualityReviewText(context, 'publication')} · ${qualityReviewText(context, widget.course['status'] as String)}',
                ),
              const SizedBox(height: 16),
              DropdownButtonFormField<String>(
                initialValue: _status,
                isExpanded: true,
                decoration: InputDecoration(
                  labelText: qualityReviewText(context, 'quality'),
                ),
                items: _statuses
                    .map(
                      (entry) => DropdownMenuItem(
                        value: entry,
                        child: Text(
                          qualityReviewText(context, entry),
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    )
                    .toList(),
                onChanged: _saving
                    ? null
                    : (value) => setState(() => _status = value!),
              ),
              TextField(
                controller: _note,
                enabled: !_saving,
                maxLength: 5000,
                minLines: 3,
                maxLines: 6,
                decoration: InputDecoration(
                  labelText: qualityReviewText(context, 'note'),
                ),
              ),
              Text(
                qualityReviewText(context, 'hint'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(qualityReviewText(context, 'featured')),
                value: _featured,
                onChanged: _saving
                    ? null
                    : (value) => setState(() => _featured = value),
              ),
              if (_failure != null)
                Text(
                  _failure!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.pop(context, false),
          child: Text(qualityReviewText(context, 'cancel')),
        ),
        FilledButton(
          onPressed: _saving ? null : _save,
          child: Text(qualityReviewText(context, _saving ? 'saving' : 'save')),
        ),
      ],
    ),
  );
}
