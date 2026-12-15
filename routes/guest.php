<?php

use App\Http\Controllers\BlogPostController;
use App\Http\Controllers\CommerceCheckoutController;
use App\Http\Controllers\KontaktController;
use App\Http\Controllers\ClubNewsletterPageController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\OrganizationJobController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PublicBlogFeedController;
use App\Http\Controllers\PublicClubController;
use App\Http\Controllers\PublicDiscoveryController;
use App\Http\Controllers\PublicLearningController;
use App\Http\Controllers\PublicMarketplaceController;
use App\Http\Controllers\PublicSponsorController;
use App\Http\Controllers\SponsorInquiryController;
use App\Http\Controllers\UserLanguageController;
use App\Http\Middleware\EnsureIdempotentApiRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\LearningCourse;
use App\Models\MarketplaceProduct;
use App\Services\PublicDiscoveryService;
use App\Support\LocalizedPublicUrl;
use App\Support\SupportedLocale;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->name('welcome');

Route::get('/robots.txt', function (Request $request) {
    $baseUrl = url('/');

    $response = response("User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /dashboard\nDisallow: /settings\nDisallow: /conversations\nDisallow: /messages\nSitemap: {$baseUrl}/sitemap.xml\n", 200, [
        'Content-Type' => 'text/plain',
        'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
    ]);
    $response->setEtag(sha1((string) $response->getContent()));
    $response->isNotModified($request);

    return $response;
})->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])->name('robots');

Route::get('/sitemap.xml', function (Request $request, PublicDiscoveryService $discovery) {
    $cacheKey = 'public:sitemap:v7:'.sha1(url('/')).':'.BlogPost::publicCacheVersion();
    $xml = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($discovery) {
        $staticRoutes = [
            ['loc' => route('welcome'), 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['loc' => route('guest.vereine'), 'priority' => '0.8', 'changefreq' => 'daily'],
            ['loc' => route('guest.events'), 'priority' => '0.7', 'changefreq' => 'daily'],
            ['loc' => route('guest.sports'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['loc' => route('guest.cities'), 'priority' => '0.7', 'changefreq' => 'daily'],
            ['loc' => route('guest.pricing'), 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => route('guest.blog.index'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('guest.jobs'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['loc' => route('guest.sponsors'), 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => route('guest.werbeagentur'), 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => route('guest.e-learning'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('guest.gamification'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('guest.top-inhalte'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('guest.marketplace'), 'priority' => '0.7', 'changefreq' => 'daily'],
            ['loc' => route('legal.imprint'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('policy.show'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.account-deletion'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.club-deletion'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.data-erasure'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('terms.show'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.community'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.minors'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.cookies'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.withdrawal'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('legal.reporting'), 'priority' => '0.3', 'changefreq' => 'yearly'],
        ];

        $publishedBlogPosts = BlogPost::query()
            ->published()
            ->whereNotNull('slug')
            ->latest('published_at')
            ->limit(LocalizedPublicUrl::SITEMAP_MAX_BLOG_POSTS)
            ->get(['id', 'slug', 'content_locale', 'translation_group', 'updated_at', 'published_at']);
        $blogTranslationGroups = $publishedBlogPosts->groupBy(
            fn (BlogPost $post): string => $post->translation_group ?: 'post:'.$post->id,
        );
        $blogRoutes = $publishedBlogPosts->map(function (BlogPost $post) use ($blogTranslationGroups): array {
            $variants = $blogTranslationGroups->get(
                $post->translation_group ?: 'post:'.$post->id,
                collect([$post]),
            );
            $alternates = $variants
                ->sortBy(fn (BlogPost $variant): int => array_search($variant->content_locale, SupportedLocale::ALL, true) ?: 0)
                ->map(fn (BlogPost $variant): array => [
                    'hreflang' => $variant->content_locale,
                    'href' => LocalizedPublicUrl::forLocale(
                        route('guest.blog.show', $variant->slug),
                        $variant->content_locale,
                    ),
                ])
                ->unique('hreflang')
                ->values();
            $default = $alternates->firstWhere('hreflang', SupportedLocale::DEFAULT)
                ?? $alternates->first();
            if ($default) {
                $alternates->push([
                    'hreflang' => 'x-default',
                    'href' => $default['href'],
                ]);
            }

            return [
                'loc' => route('guest.blog.show', $post->slug),
                'fixed_locale' => $post->content_locale,
                'alternates' => $alternates->all(),
                'lastmod' => optional($post->updated_at ?? $post->published_at)->toAtomString(),
                'priority' => '0.7',
                'changefreq' => 'monthly',
            ];
        });

        $blogCategoryRoutes = BlogCategory::query()
            ->where('is_active', true)
            ->whereHas('posts', fn ($query) => $query->published())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(LocalizedPublicUrl::SITEMAP_MAX_BLOG_CATEGORIES)
            ->get(['slug', 'updated_at'])
            ->map(fn (BlogCategory $category) => [
                'loc' => route('guest.blog.category', $category->slug),
                'lastmod' => optional($category->updated_at)->toAtomString(),
                'priority' => '0.6',
                'changefreq' => 'weekly',
            ]);

        $publishedLearningCourses = LearningCourse::query()
            ->publishedPublic()
            ->latest('published_at')
            ->limit(LocalizedPublicUrl::SITEMAP_MAX_LEARNING_COURSES)
            ->get(['id', 'language', 'translation_group', 'updated_at', 'published_at']);
        $learningTranslationGroups = $publishedLearningCourses->groupBy(
            fn (LearningCourse $course): string => $course->translation_group ?: 'course:'.$course->id,
        );
        $learningCourseRoutes = $publishedLearningCourses->map(
            function (LearningCourse $course) use ($learningTranslationGroups): array {
                $variants = $learningTranslationGroups->get(
                    $course->translation_group ?: 'course:'.$course->id,
                    collect([$course]),
                );
                $alternates = $variants
                    ->sortBy(fn (LearningCourse $variant): int => array_search($variant->language, SupportedLocale::ALL, true) ?: 0)
                    ->map(fn (LearningCourse $variant): array => [
                        'hreflang' => $variant->language,
                        'href' => LocalizedPublicUrl::forLocale(
                            route('guest.learning.courses.show', $variant),
                            $variant->language,
                        ),
                    ])
                    ->unique('hreflang')
                    ->values();
                $default = $alternates->firstWhere('hreflang', SupportedLocale::DEFAULT)
                    ?? $alternates->first();
                if ($default) {
                    $alternates->push([
                        'hreflang' => 'x-default',
                        'href' => $default['href'],
                    ]);
                }

                return [
                    'loc' => route('guest.learning.courses.show', $course),
                    'fixed_locale' => $course->language,
                    'alternates' => $alternates->all(),
                    'lastmod' => optional($course->updated_at ?? $course->published_at)->toAtomString(),
                    'priority' => '0.6',
                    'changefreq' => 'monthly',
                ];
            },
        );

        $marketplaceProducts = MarketplaceProduct::query()
            ->where('status', 'published')
            ->where(function ($query) {
                $query
                    ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                    ->orWhere('product_type', 'digital')
                    ->orWhere(function ($query) {
                        $query
                            ->where('manages_stock', true)
                            ->where(function ($stockQuery) {
                                $stockQuery
                                    ->whereHas('inventories', fn ($inventoryQuery) => $inventoryQuery->availableForCountry('DE'))
                                    ->orWhere(function ($legacyQuery) {
                                        $legacyQuery
                                            ->whereDoesntHave('inventories')
                                            ->whereNotNull('stock_quantity')
                                            ->where('stock_quantity', '>', 0);
                                    });
                            });
                    })
                    ->orWhere(function ($query) {
                        $query
                            ->where('manages_stock', false)
                            ->whereIn('category', ['camp', 'service']);
                    });
            })
            ->where(function ($query) {
                $query
                    ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                    ->orWhere('product_type', 'digital')
                    ->orWhereNull('available_countries')
                    ->orWhereJsonLength('available_countries', 0)
                    ->orWhereJsonContains('available_countries', 'DE');
            })
            ->latest('updated_at')
            ->limit(500)
            ->get(['id', 'updated_at', 'club_id', 'user_id']);

        $marketplaceProductRoutes = $marketplaceProducts
            ->map(fn (MarketplaceProduct $product) => [
                'loc' => route('guest.marketplace.products.show', $product),
                'lastmod' => optional($product->updated_at)->toAtomString(),
                'priority' => '0.6',
                'changefreq' => 'weekly',
            ]);

        $marketplaceProviderRoutes = $marketplaceProducts
            ->flatMap(function (MarketplaceProduct $product) {
                if ($product->club_id) {
                    return [[
                        'loc' => route('guest.marketplace.providers.show', ['type' => 'club', 'id' => $product->club_id]),
                        'lastmod' => optional($product->updated_at)->toAtomString(),
                        'priority' => '0.5',
                        'changefreq' => 'weekly',
                    ]];
                }

                if ($product->user_id) {
                    return [[
                        'loc' => route('guest.marketplace.providers.show', ['type' => 'user', 'id' => $product->user_id]),
                        'lastmod' => optional($product->updated_at)->toAtomString(),
                        'priority' => '0.5',
                        'changefreq' => 'weekly',
                    ]];
                }

                return [];
            })
            ->unique('loc')
            ->values();

        $routes = collect($staticRoutes)
            ->merge($blogCategoryRoutes)
            ->merge($blogRoutes)
            ->merge($learningCourseRoutes)
            ->merge($marketplaceProductRoutes)
            ->merge($marketplaceProviderRoutes)
            ->merge($discovery->sitemapRoutes())
            ->unique('loc')
            ->take(LocalizedPublicUrl::SITEMAP_MAX_BASE_URLS)
            ->values();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        foreach ($routes as $url) {
            $routeLocales = isset($url['fixed_locale'])
                ? [$url['fixed_locale']]
                : SupportedLocale::ALL;

            foreach ($routeLocales as $locale) {
                $localizedUrl = LocalizedPublicUrl::forLocale($url['loc'], $locale);
                $xml .= "  <url>\n";
                $xml .= '    <loc>'.e($localizedUrl)."</loc>\n";
                if (! empty($url['lastmod'])) {
                    $xml .= '    <lastmod>'.e($url['lastmod'])."</lastmod>\n";
                }
                $xml .= '    <changefreq>'.e($url['changefreq'])."</changefreq>\n";
                $xml .= '    <priority>'.e($url['priority'])."</priority>\n";
                foreach ($url['alternates'] ?? LocalizedPublicUrl::alternates($url['loc']) as $alternate) {
                    $xml .= '    <xhtml:link rel="alternate" hreflang="'.e($alternate['hreflang']).'" href="'.e($alternate['href']).'" />'."\n";
                }
                $xml .= "  </url>\n";
            }
        }

        $xml .= '</urlset>';

        return $xml;
    });

    $response = response($xml, 200, [
        'Content-Type' => 'application/xml',
        'Cache-Control' => 'public, max-age=0, no-cache, must-revalidate',
    ]);
    $response->setEtag(sha1($xml));
    $response->isNotModified($request);

    return $response;
})->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])->name('sitemap');

Route::get('/blog/rss.xml', PublicBlogFeedController::class)
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
    ->name('guest.blog.rss');

Route::get('/rss.xml', PublicBlogFeedController::class)
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
    ->name('guest.blog.rss.alias');

Route::get('/top-inhalte', fn () => Inertia::render('Guest/Top-Inhalte', [
    'canLogin' => Route::has('login'),
    'canRegister' => Route::has('register'),
]))->name('guest.top-inhalte');

Route::redirect('/preise', '/abos', 301);
Route::get('/abos', [PricingController::class, 'index'])->name('guest.pricing');

Route::get('/jobs', [OrganizationJobController::class, 'publicIndex'])->name('guest.jobs');
Route::delete('/jobs/applications/{application}', [OrganizationJobController::class, 'withdraw'])
    ->whereNumber('application')->middleware('auth')->name('guest.jobs.withdraw');
Route::post('/jobs/{organizationJob}/interest', [OrganizationJobController::class, 'submitInterest'])->name('guest.jobs.interest');
Route::get('/sponsoren', [PublicSponsorController::class, 'index'])->name('guest.sponsors');
Route::post('/sponsoren/anfragen', [SponsorInquiryController::class, 'store'])->middleware(['auth', 'throttle:10,1'])->name('guest.sponsors.inquiries.store');
Route::delete('/sponsoren/anfragen/{inquiry}', [SponsorInquiryController::class, 'withdraw'])->middleware('auth')->name('guest.sponsors.inquiries.withdraw');

Route::get('/werbeagentur-fuer-vereine', fn () => Inertia::render('Guest/Werbeagentur', [
    'canLogin' => Route::has('login'),
    'canRegister' => Route::has('register'),
]))->name('guest.werbeagentur');

Route::get('/werbeagentur-für-vereine', fn () => redirect()->route('guest.werbeagentur', [], 301));

Route::post('/werbeagentur-fuer-vereine/anfrage', [CommerceCheckoutController::class, 'storePublicWebsiteRequest'])
    ->middleware('throttle:content-reports')
    ->name('guest.werbeagentur.request');

Route::get('/e-learning', [PublicLearningController::class, 'index'])->name('guest.e-learning');
Route::get('/e-learning/courses/{course}', [PublicLearningController::class, 'show'])->name('guest.learning.courses.show');
Route::get('/e-learning/certificates/{code}', [PublicLearningController::class, 'verifyCertificate'])->name('guest.learning.certificates.verify');

Route::get('/gamification', fn () => Inertia::render('Guest/Gamification', [
    'canLogin' => Route::has('login'),
    'canRegister' => Route::has('register'),
]))->name('guest.gamification');

Route::get('/vereine', [PublicClubController::class, 'index'])->name('guest.vereine');
Route::get('/vereine/{club}', [PublicDiscoveryController::class, 'club'])->whereNumber('club')->name('guest.clubs.show');
Route::post('/vereine/{club}/newsletter', [ClubNewsletterPageController::class, 'subscribe'])
    ->whereNumber('club')
    ->middleware('throttle:5,1')
    ->name('guest.newsletter.subscribe');
Route::get('/newsletter/bestaetigen/{token}', [ClubNewsletterPageController::class, 'confirm'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:20,1')
    ->name('guest.newsletter.confirm');
Route::get('/newsletter/abbestellen/{token}', [ClubNewsletterPageController::class, 'unsubscribe'])
    ->where('token', '[A-Za-z0-9.]+')
    ->middleware('throttle:20,1')
    ->name('guest.newsletter.unsubscribe');
Route::get('/veranstaltungen', [PublicDiscoveryController::class, 'events'])->name('guest.events');
Route::get('/veranstaltungen/{event}', [PublicDiscoveryController::class, 'event'])->whereNumber('event')->name('guest.events.show');
Route::get('/sportarten', [PublicDiscoveryController::class, 'sports'])->name('guest.sports');
Route::get('/sportarten/{sport:slug}', [PublicDiscoveryController::class, 'sport'])->name('guest.sports.show');
Route::get('/sportstaedte', [PublicDiscoveryController::class, 'cities'])->name('guest.cities');
Route::get('/sport-in/{country}/{city}', [PublicDiscoveryController::class, 'city'])
    ->where(['country' => '[a-zA-Z]{2}', 'city' => '[a-zA-Z0-9-]{1,120}'])
    ->name('guest.cities.show');
Route::get('/marketplace', [PublicMarketplaceController::class, 'index'])->name('guest.marketplace');
Route::get('/marketplace/providers/{type}/{id}', [PublicMarketplaceController::class, 'provider'])->name('guest.marketplace.providers.show');
Route::get('/marketplace/products/{product}', [PublicMarketplaceController::class, 'show'])->name('guest.marketplace.products.show');
Route::post('/marketplace/products/{product}/checkout', [PublicMarketplaceController::class, 'checkout'])
    ->middleware(['throttle:payment-actions', EnsureIdempotentApiRequest::class])
    ->name('guest.marketplace.products.checkout');
Route::post('/marketplace/orders/{order}/{token}/returns', [CommerceCheckoutController::class, 'guestReturn'])->name('commerce-checkout.guest.returns.store');

Route::get('/blog', [BlogPostController::class, 'publicIndex'])->name('guest.blog.index');
Route::get('/blog/kategorie/{blogCategory:slug}', [BlogPostController::class, 'publicCategory'])->name('guest.blog.category');
Route::get('/blog/{blogPost:slug}', [BlogPostController::class, 'publicShow'])->name('guest.blog.show');

Route::get('/impressum', [LegalPageController::class, 'imprint'])->name('legal.imprint');
Route::get('/datenschutz', [LegalPageController::class, 'privacy'])->name('policy.show');
Route::get('/konto-loeschen', [LegalPageController::class, 'accountDeletion'])->name('legal.account-deletion');
Route::get('/verein-loeschen', [LegalPageController::class, 'clubDeletion'])->name('legal.club-deletion');
Route::get('/daten-loeschen', [LegalPageController::class, 'dataErasure'])->name('legal.data-erasure');
Route::get('/agb', [LegalPageController::class, 'terms'])->name('terms.show');
Route::get('/community-richtlinien', [LegalPageController::class, 'community'])->name('legal.community');
Route::get('/jugendschutz', [LegalPageController::class, 'minors'])->name('legal.minors');
Route::get('/cookies', [LegalPageController::class, 'cookies'])->name('legal.cookies');
Route::get('/widerruf', [LegalPageController::class, 'withdrawal'])->name('legal.withdrawal');
Route::get('/kontakt-und-melden', [LegalPageController::class, 'reporting'])->name('legal.reporting');

Route::post('/user/language', UserLanguageController::class)
    ->middleware('purpose:product_operation')
    ->name('user.language.update');

Route::post('/standort/anlegen', [KontaktController::class, 'store'])->name('contact.store');
