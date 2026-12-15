import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/editorial_rich_editor.dart';
import 'editorial_management_screen.dart';

class BlogMediaCenterScreen extends StatefulWidget {
  const BlogMediaCenterScreen({super.key});

  @override
  State<BlogMediaCenterScreen> createState() => _BlogMediaCenterScreenState();
}

class _BlogMediaCenterScreenState extends State<BlogMediaCenterScreen> {
  final _search = TextEditingController();
  Future<JsonMap>? _future;
  String _category = '';
  String _query = '';
  int _page = 1;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String t(String key) => AirmiusScope.of(context).t(key);

  bool get _canManage {
    final user = AirmiusServicesScope.of(context).authState.user;
    return user?.can('blog.view') == true ||
        user?.can('blog.create') == true ||
        user?.hasAnyRole(const [
              'redaktor',
              'media_manager',
              'super_admin',
              'admin',
            ]) ==
            true;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _client.publicBlog();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _load({int? page}) {
    if (!mounted) return;
    setState(() {
      if (page == null) _query = _search.text.trim();
      _page = page ?? 1;
      _future = _client.publicBlog(
        query: _query,
        category: _category,
        page: _page,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            Theme.of(context).colorScheme.surface,
        surfaceTintColor: Colors.transparent,
        title: Text(
          t('content.blogTitle'),
          style: const TextStyle(fontWeight: FontWeight.w900),
        ),
        actions: [
          if (_canManage)
            IconButton(
              tooltip: t('editorial.open'),
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const EditorialManagementScreen(),
                ),
              ).then((_) => _load()),
              icon: const Icon(Icons.edit_note_outlined),
            ),
          IconButton(
            tooltip: t('content.reload'),
            onPressed: _load,
            icon: const Icon(Icons.refresh_outlined),
          ),
        ],
      ),
      body: FutureBuilder<JsonMap>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return _ContentError(onRetry: () => _load(page: _page));
          }
          final posts = _contentList(snapshot.data?['data']);
          final categories = _contentList(snapshot.data?['categories']);
          final meta = _contentMap(snapshot.data?['meta']);
          final current = _contentInt(meta['current_page'], fallback: _page);
          final last = _contentInt(meta['last_page'], fallback: 1);
          final pager = switch (AirmiusScope.of(context).language) {
            AirmiusLanguage.de => ('Zurück', 'Weiter'),
            AirmiusLanguage.fr => ('Précédent', 'Suivant'),
            AirmiusLanguage.ar => ('السابق', 'التالي'),
            AirmiusLanguage.en => ('Previous', 'Next'),
          };

          return PageFrame(
            title: t('content.blogTitle'),
            subtitle: t('content.blogSubtitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AirmiusPanel(
                  gradient: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Eyebrow(t('content.knowledge')),
                      const SizedBox(height: 8),
                      Text(
                        t('content.blogHero'),
                        style: TextStyle(
                          color: airmiusTextColor(context),
                          fontSize: 22,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        t('content.publishedOnly'),
                        style: TextStyle(
                          color: airmiusMutedColor(context),
                          height: 1.4,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: _search,
                  textInputAction: TextInputAction.search,
                  onSubmitted: (_) => _load(),
                  decoration: InputDecoration(
                    hintText: t('content.search'),
                    prefixIcon: const Icon(Icons.search_outlined),
                    suffixIcon: IconButton(
                      tooltip: t('content.search'),
                      onPressed: _load,
                      icon: const Icon(Icons.arrow_forward_outlined),
                    ),
                  ),
                ),
                if (categories.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        _CategoryChip(
                          label: t('content.all'),
                          selected: _category.isEmpty,
                          onTap: () {
                            _category = '';
                            _load();
                          },
                        ),
                        ...categories.map(
                          (category) => Padding(
                            padding: const EdgeInsetsDirectional.only(start: 8),
                            child: _CategoryChip(
                              label: _contentText(category['name']),
                              selected:
                                  _category == _contentText(category['slug']),
                              onTap: () {
                                _category = _contentText(category['slug']);
                                _load();
                              },
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),
                Text(
                  t('content.articleCount').replaceFirst(
                    '{count}',
                    '${_contentInt(meta['total'], fallback: posts.length)}',
                  ),
                  style: TextStyle(
                    color: airmiusMutedColor(context),
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 10),
                if (posts.isEmpty)
                  AirmiusPanel(
                    child: Text(
                      t('content.emptyBlog'),
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        color: airmiusMutedColor(context),
                        height: 1.4,
                      ),
                    ),
                  )
                else
                  ...posts.map(
                    (post) => Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: _PostCard(
                        post: post,
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => _PublicBlogPostScreen(
                              slug: _contentText(post['slug']),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                if (last > 1 || current > 1)
                  Wrap(
                    alignment: WrapAlignment.center,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 12,
                    children: [
                      TextButton(
                        onPressed: current > 1
                            ? () => _load(page: current - 1)
                            : null,
                        child: Text(pager.$1),
                      ),
                      Text('$current / $last'),
                      TextButton(
                        onPressed: current < last
                            ? () => _load(page: current + 1)
                            : null,
                        child: Text(pager.$2),
                      ),
                    ],
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _PostCard extends StatelessWidget {
  const _PostCard({required this.post, required this.onTap});

  final JsonMap post;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    final imageUrl = _contentText(post['cover_image_url']);
    final category = _contentText(_contentMap(post['category'])['name']);
    return AirmiusPanel(
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (imageUrl.isNotEmpty)
            _BlogCoverImage(
              url: imageUrl,
              height: 170,
              borderRadius: 14,
              semanticLabel: _contentText(
                post['title'],
                fallback: t('content.article'),
              ),
            ),
          if (imageUrl.isNotEmpty) const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (category.isNotEmpty) StatusPill(category),
              StatusPill(
                t('content.readingMinutes').replaceFirst(
                  '{count}',
                  '${_contentInt(post['reading_time_minutes'], fallback: 1)}',
                ),
                color: Theme.of(context).colorScheme.secondary,
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            _contentText(post['title'], fallback: t('content.article')),
            style: TextStyle(
              color: airmiusTextColor(context),
              fontSize: 18,
              fontWeight: FontWeight.w900,
              height: 1.2,
            ),
          ),
          if (_contentText(post['excerpt']).isNotEmpty) ...[
            const SizedBox(height: 7),
            Text(
              _contentText(post['excerpt']),
              maxLines: 3,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: airmiusMutedColor(context), height: 1.4),
            ),
          ],
          const SizedBox(height: 10),
          Row(
            children: [
              Icon(
                Icons.person_outline,
                size: 18,
                color: airmiusMutedColor(context),
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  _contentText(
                    _contentMap(post['author'])['name'],
                    fallback: 'Airmius',
                  ),
                  style: TextStyle(color: airmiusMutedColor(context)),
                ),
              ),
              Text(
                t('content.read'),
                style: TextStyle(
                  color: airmiusAccentColor(context),
                  fontWeight: FontWeight.w900,
                ),
              ),
              Icon(Icons.chevron_right, color: airmiusAccentColor(context)),
            ],
          ),
        ],
      ),
    );
  }
}

class _PublicBlogPostScreen extends StatefulWidget {
  const _PublicBlogPostScreen({required this.slug});

  final String slug;

  @override
  State<_PublicBlogPostScreen> createState() => _PublicBlogPostScreenState();
}

class _PublicBlogPostScreenState extends State<_PublicBlogPostScreen> {
  Future<JsonMap>? _future;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _client.publicBlogPost(widget.slug);
  }

  void _reload() {
    setState(() {
      _future = _client.publicBlogPost(widget.slug);
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Scaffold(
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            Theme.of(context).colorScheme.surface,
        surfaceTintColor: Colors.transparent,
        title: FutureBuilder<JsonMap>(
          future: _future,
          builder: (context, snapshot) => Text(
            _contentText(
              _contentMap(snapshot.data?['data'])['title'],
              fallback: t('content.article'),
            ),
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ),
      body: FutureBuilder<JsonMap>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return _ContentError(onRetry: _reload);
          }
          final post = _contentMap(snapshot.data?['data']);
          if (post.isEmpty) return _ContentError(onRetry: _reload);
          final imageUrl = _contentText(post['cover_image_url']);
          final category = _contentText(_contentMap(post['category'])['name']);
          return PageFrame(
            title: _contentText(post['title'], fallback: t('content.article')),
            subtitle: _contentText(post['excerpt']),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  _contentText(post['title'], fallback: t('content.article')),
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 14),
                if (imageUrl.isNotEmpty)
                  _BlogCoverImage(
                    url: imageUrl,
                    height: 230,
                    borderRadius: 18,
                    semanticLabel: _contentText(
                      post['title'],
                      fallback: t('content.article'),
                    ),
                  ),
                const SizedBox(height: 14),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    if (category.isNotEmpty) StatusPill(category),
                    StatusPill(
                      t('content.readingMinutes').replaceFirst(
                        '{count}',
                        '${_contentInt(post['reading_time_minutes'], fallback: 1)}',
                      ),
                      color: Theme.of(context).colorScheme.secondary,
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                AirmiusPanel(
                  child: _contentText(post['content_html']).isNotEmpty
                      ? EditorialHtmlPreview(
                          htmlContent: _contentText(post['content_html']),
                        )
                      : SelectableText(
                          _contentText(
                            post['content_text'],
                            fallback: t('content.noContent'),
                          ),
                          style: TextStyle(
                            color: airmiusTextColor(context),
                            fontSize: 16,
                            height: 1.65,
                          ),
                        ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _BlogCoverImage extends StatelessWidget {
  const _BlogCoverImage({
    required this.url,
    required this.height,
    required this.borderRadius,
    required this.semanticLabel,
  });
  final String url;
  final double height;
  final double borderRadius;
  final String semanticLabel;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(borderRadius),
    child: ColoredBox(
      color: Theme.of(context).colorScheme.surface,
      child: Image.network(
        url,
        height: height,
        width: double.infinity,
        fit: BoxFit.contain,
        semanticLabel: semanticLabel,
        errorBuilder: (_, _, _) => SizedBox(
          height: height,
          child: const Center(child: Icon(Icons.broken_image_outlined)),
        ),
      ),
    ),
  );
}

class _CategoryChip extends StatelessWidget {
  const _CategoryChip({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ChoiceChip(
      label: Text(label),
      selected: selected,
      onSelected: (_) => onTap(),
      selectedColor: airmiusAccentColor(context).withValues(alpha: 0.22),
      backgroundColor: airmiusSurfaceSoftColor(context),
      side: BorderSide(
        color: selected
            ? airmiusAccentColor(context)
            : airmiusBorderColor(context),
      ),
      labelStyle: TextStyle(
        color: selected
            ? airmiusAccentColor(context)
            : airmiusMutedColor(context),
        fontWeight: FontWeight.w900,
      ),
    );
  }
}

class _ContentError extends StatelessWidget {
  const _ContentError({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              Icons.article_outlined,
              color: Theme.of(context).colorScheme.error,
              size: 44,
            ),
            const SizedBox(height: 12),
            Text(t('content.loadError')),
            const SizedBox(height: 12),
            AirmiusButton(
              label: t('content.retry'),
              icon: Icons.refresh_outlined,
              onPressed: onRetry,
            ),
          ],
        ),
      ),
    );
  }
}

JsonMap _contentMap(Object? value) =>
    value is Map<String, dynamic> ? value : <String, dynamic>{};

List<JsonMap> _contentList(Object? value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList()
    : <JsonMap>[];

String _contentText(Object? value, {String fallback = ''}) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? fallback : text;
}

int _contentInt(Object? value, {int fallback = 0}) =>
    value is int ? value : int.tryParse('${value ?? ''}') ?? fallback;
