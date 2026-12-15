import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_services_scope.dart';

class LearningCreatorApplicationsScreen extends StatefulWidget {
  const LearningCreatorApplicationsScreen({
    super.key,
    this.review = false,
    this.applicationId,
  });
  final int? applicationId;
  final bool review;
  @override
  State<LearningCreatorApplicationsScreen> createState() => _CreatorState();
}

class _CreatorState extends State<LearningCreatorApplicationsScreen> {
  Future<AirmiusJson>? _future;
  late bool _review;
  int _page = 1;
  bool _busy = false;
  String? _error;
  final _form = GlobalKey<FormState>();
  final _topic = TextEditingController(),
      _experience = TextEditingController(),
      _message = TextEditingController();
  String _kind = 'athlete';
  int? _club;
  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void initState() {
    super.initState();
    _review = widget.review;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  Future<AirmiusJson> _load() async => Map<String, dynamic>.from(
    (await _client.creatorApplications(
          review: _review,
          page: _page,
          applicationId: widget.applicationId,
        ))['data']
        as Map,
  );
  void _reload() => setState(() {
    _future = _load();
  });
  @override
  void dispose() {
    _topic.dispose();
    _experience.dispose();
    _message.dispose();
    super.dispose();
  }

  Future<void> _save(
    Future<AirmiusJson> Function() action,
    String fallback,
  ) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final response = await action();
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text('${response['message'] ?? ''}')));
      _reload();
    } catch (error) {
      if (mounted) {
        setState(
          () => _error = error is AirmiusApiException
              ? error.userMessage
              : fallback,
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _reply(Map application, Map labels) async {
    final controller = TextEditingController();
    String status = 'pending';
    final key = GlobalKey<FormState>();
    final result = await showDialog<AirmiusJson>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: Text('${labels['reply']}'),
          content: SingleChildScrollView(
            child: Form(
              key: key,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  TextFormField(
                    controller: controller,
                    maxLines: 4,
                    maxLength: 4000,
                    decoration: InputDecoration(
                      labelText: '${labels['message']}',
                    ),
                    validator: (v) => (v ?? '').trim().isEmpty
                        ? '${labels['message']}'
                        : null,
                  ),
                  DropdownButtonFormField<String>(
                    initialValue: status,
                    decoration: InputDecoration(
                      labelText: '${labels['status']}',
                    ),
                    items: ['pending', 'approved', 'rejected']
                        .map(
                          (s) => DropdownMenuItem(
                            value: s,
                            child: Text('${labels[s]}'),
                          ),
                        )
                        .toList(),
                    onChanged: (v) => update(() => status = v!),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () {
                if (key.currentState!.validate()) {
                  Navigator.pop(context, <String, dynamic>{
                    'message': controller.text.trim(),
                    'status': status,
                  });
                }
              },
              child: Text('${labels['send']}'),
            ),
          ],
        ),
      ),
    );
    controller.dispose();
    if (result != null && mounted) {
      await _save(
        () => _client.replyCreatorApplication(application['id'] as int, result),
        '${labels['error']}',
      );
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Creator')),
    body: FutureBuilder<AirmiusJson>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.hasError) {
          return Center(
            child: IconButton(
              icon: const Icon(Icons.refresh),
              onPressed: _reload,
            ),
          );
        }
        if (!snapshot.hasData) {
          return const Center(child: CircularProgressIndicator());
        }
        final data = snapshot.data!,
            labels = data['labels'] as Map,
            pagination = data['applications'] as Map;
        final clubs = data['clubs'] as List;
        Widget field(TextEditingController controller, String label, int max) =>
            Padding(
              padding: const EdgeInsets.only(bottom: 16),
              child: TextFormField(
                controller: controller,
                maxLength: max,
                maxLines: max > 200 ? 3 : 1,
                decoration: InputDecoration(labelText: label),
                validator: (v) => (v ?? '').trim().isEmpty ? label : null,
              ),
            );
        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              '${labels[_review ? 'review_title' : 'title']}',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            Text('${labels['required']}'),
            if (data['canReview'] == true)
              TextButton(
                onPressed: _busy
                    ? null
                    : () {
                        _review = !_review;
                        _page = 1;
                        _reload();
                      },
                child: Text('${labels[_review ? 'mine' : 'review']}'),
              ),
            if (_error != null)
              Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            if (!_review)
              Form(
                key: _form,
                child: Column(
                  children: [
                    DropdownButtonFormField<String>(
                      initialValue: _kind,
                      decoration: InputDecoration(
                        labelText: '${labels['kind']}',
                      ),
                      items: ['athlete', 'trainer', 'club']
                          .map(
                            (s) => DropdownMenuItem(
                              value: s,
                              child: Text('${labels[s]}'),
                            ),
                          )
                          .toList(),
                      onChanged: _busy
                          ? null
                          : (v) => setState(() => _kind = v!),
                    ),
                    if (_kind == 'club')
                      DropdownButtonFormField<int>(
                        initialValue: _club,
                        decoration: InputDecoration(
                          labelText: '${labels['club']}',
                        ),
                        items: clubs
                            .map(
                              (c) => DropdownMenuItem<int>(
                                value: c['id'] as int,
                                child: Text('${c['name']}'),
                              ),
                            )
                            .toList(),
                        onChanged: (v) => setState(() => _club = v),
                        validator: (v) =>
                            v == null ? '${labels['club']}' : null,
                      ),
                    field(_topic, '${labels['topic']}', 200),
                    field(_experience, '${labels['experience']}', 2000),
                    field(_message, '${labels['message']}', 4000),
                    FilledButton(
                      onPressed: _busy
                          ? null
                          : () {
                              if (_form.currentState!.validate()) {
                                _save(
                                  () => _client.submitCreatorApplication({
                                    'kind': _kind,
                                    'club_id': _kind == 'club' ? _club : null,
                                    'topic': _topic.text.trim(),
                                    'experience': _experience.text.trim(),
                                    'message': _message.text.trim(),
                                  }),
                                  '${labels['error']}',
                                );
                              }
                            },
                      child: Text('${labels['submit']}'),
                    ),
                  ],
                ),
              ),
            if ((pagination['data'] as List).isEmpty)
              Padding(
                padding: const EdgeInsets.all(16),
                child: Text('${labels['empty']}'),
              ),
            for (final a in pagination['data'] as List)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        '${a['application_data']['topic']}',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      Text(
                        '${a['user']['name']} · ${labels[a['application_data']['kind']]}',
                      ),
                      if (a['application_data']['club_name'] != null)
                        Text('${a['application_data']['club_name']}'),
                      Text('${labels[a['status']]}'),
                      Text('${a['application_data']['experience']}'),
                      Text('${a['message']}'),
                      for (final reply
                          in a['application_data']['replies'] as List)
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text('${reply['message']}'),
                          subtitle: Text(
                            '${reply['author']} · ${labels[reply['status']]} · ${reply['created_at']}',
                          ),
                        ),
                      if (_review)
                        TextButton(
                          onPressed: _busy
                              ? null
                              : () => _reply(a as Map, labels),
                          child: Text('${labels['reply']}'),
                        ),
                    ],
                  ),
                ),
              ),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                TextButton(
                  onPressed: pagination['prev_page_url'] == null || _busy
                      ? null
                      : () {
                          _page--;
                          _reload();
                        },
                  child: Text('${labels['previous']}'),
                ),
                TextButton(
                  onPressed: pagination['next_page_url'] == null || _busy
                      ? null
                      : () {
                          _page++;
                          _reload();
                        },
                  child: Text('${labels['next']}'),
                ),
              ],
            ),
          ],
        );
      },
    ),
  );
}
