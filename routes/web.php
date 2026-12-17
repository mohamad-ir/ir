<?php

use App\Http\Controllers;
use App\Http\Controllers\Auth;
use Illuminate\Support\Facades\Route;

// Web installer (only reachable before installation completes)
Route::prefix('install')->name('install.')->controller(Controllers\InstallController::class)->group(function () {
    Route::get('/', 'welcome')->name('welcome');
    Route::get('/database', 'database')->name('database');
    Route::post('/database', 'saveDatabase')->name('database.save');
    Route::get('/admin', 'admin')->name('admin');
    Route::post('/admin', 'saveAdmin')->name('admin.save');
    Route::get('/done', 'done')->name('done');
});

Route::get('/', [Controllers\PageController::class, 'home'])->name('home');

// OCT case library
Route::get('/cases', [Controllers\CaseController::class, 'index'])->name('cases.index');
Route::get('/case-of-the-week', [Controllers\CaseController::class, 'caseOfWeek'])->name('cases.week');
Route::get('/cases/{slug}', [Controllers\CaseController::class, 'show'])->name('cases.show');

// Articles
Route::get('/articles', [Controllers\ArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/category/{category:slug}', [Controllers\ArticleController::class, 'category'])->name('articles.category');
Route::get('/articles/{slug}', [Controllers\ArticleController::class, 'show'])->name('articles.show');

// Videos
Route::get('/videos', [Controllers\VideoController::class, 'index'])->name('videos.index');
Route::get('/videos/{slug}', [Controllers\VideoController::class, 'show'])->name('videos.show');

// FRCS / FRCOphth
Route::get('/exam-prep', [Controllers\ExamController::class, 'index'])->name('exam.index');
Route::get('/exam-prep/practice', [Controllers\ExamController::class, 'practice'])->name('exam.practice');
Route::get('/exam-prep/{slug}', [Controllers\ExamController::class, 'topic'])->name('exam.topic');

// Certificates of completion (public verification)
Route::get('/certificates/{code}', [Controllers\CertificateController::class, 'show'])->name('certificates.show')->middleware('throttle:60,1');
Route::get('/certificates/{code}/download', [Controllers\CertificateController::class, 'download'])->name('certificates.download')->middleware(['auth', 'throttle:20,1']);

// Photo galleries
Route::get('/galleries', [Controllers\GalleryController::class, 'index'])->name('galleries.index');
Route::get('/galleries/{slug}', [Controllers\GalleryController::class, 'show'])->name('galleries.show');

// Courses, webinars and membership
Route::get('/courses', [Controllers\CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [Controllers\CourseController::class, 'show'])->name('courses.show');
Route::get('/courses/{slug}/lessons/{lesson}', [Controllers\CourseController::class, 'lesson'])->name('courses.lesson');
Route::get('/webinars', [Controllers\WebinarController::class, 'index'])->name('webinars.index');
Route::get('/webinars/{slug}', [Controllers\WebinarController::class, 'show'])->name('webinars.show');
Route::get('/webinars/{slug}/calendar.ics', [Controllers\WebinarController::class, 'calendar'])->name('webinars.calendar');
Route::get('/membership', [Controllers\MembershipController::class, 'show'])->name('membership');

// Visitor's preferred currency for prices and checkout
Route::post('/currency', function (\Illuminate\Http\Request $request) {
    $currency = strtoupper((string) $request->input('currency'));
    abort_unless(in_array($currency, \App\Support\Currency::enabled(), true), 422);

    return back()->withCookie(cookie()->forever(\App\Support\Currency::COOKIE, $currency));
})->name('currency')->middleware('throttle:30,1');

// Banner click counter (sent with navigator.sendBeacon)
Route::post('/color-mode', function (\Illuminate\Http\Request $request) {
    $mode = \App\Support\ColorMode::valid($request->input('mode')) ?? abort(422);
    $request->user()?->forceFill(['color_mode' => $mode])->saveQuietly();

    return response()->json(['mode' => $mode])->cookie(\App\Support\ColorMode::COOKIE, $mode, 60 * 24 * 365, '/', null, null, false);
})->name('color-mode')->middleware('throttle:30,1');

Route::post('/banner-click/{slide}', function (\App\Models\BannerSlide $slide) {
    $slide->increment('clicks_count');

    return response()->noContent();
})->name('banner.click')->middleware('throttle:30,1');

// Stripe webhooks (signature-verified, CSRF-exempt)
Route::post('/stripe/webhook', Controllers\StripeWebhookController::class)->name('stripe.webhook')->middleware('throttle:120,1');

// Topics
Route::get('/topics', [Controllers\TopicController::class, 'index'])->name('topics.index');
Route::get('/topics/{slug}', [Controllers\TopicController::class, 'show'])->name('topics.show');

Route::get('/comments/stop-reply-emails/{user}', [Controllers\AccountController::class, 'stopReplyEmails'])->name('comments.unsubscribe')->middleware(['signed', 'throttle:20,1']);

// Search
Route::get('/search', [Controllers\SearchController::class, 'index'])->name('search')->middleware('throttle:search');
Route::get('/search/suggest', [Controllers\SearchController::class, 'suggest'])->name('search.suggest')->middleware('throttle:search');

// Newsletter
Route::get('/newsletter', [Controllers\NewsletterController::class, 'show'])->name('newsletter.show');
Route::get('/newsletter/confirm/{token}', [Controllers\NewsletterController::class, 'confirm'])->name('newsletter.confirm');
Route::get('/newsletter/unsubscribe/{token}', [Controllers\NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{token}', [Controllers\NewsletterController::class, 'unsubscribeConfirm'])->name('newsletter.unsubscribe.confirm');
Route::get('/newsletter/open/{campaign}/{token}', [Controllers\NewsletterController::class, 'open'])->name('newsletter.open');
Route::get('/newsletter/click/{campaign}/{token}', [Controllers\NewsletterController::class, 'click'])->name('newsletter.click');

// Contact (falls back to a built-in page when no CMS page uses the slug)
Route::get('/contact', [Controllers\PageController::class, 'contact'])->name('contact');

// Popup views, clicks, closes and sign-ups
Route::post('/_p', [Controllers\PopupController::class, 'track'])->name('popups.track')->middleware('throttle:collect');

// First-party analytics beacons
Route::post('/_a', [Controllers\AnalyticsController::class, 'collect'])->name('analytics.collect')->middleware('throttle:collect');
Route::post('/_e', [Controllers\AnalyticsController::class, 'event'])->name('analytics.event')->middleware('throttle:collect');

// SEO endpoints
Route::get('/sitemap.xml', [Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap-{type}.xml', [Controllers\SitemapController::class, 'type'])->name('sitemap.type')->where('type', '[a-z_]+');
// Installable app (PWA)
// Requested by browsers very often: no session, cookies or CSRF work needed.
$stateless = [\Illuminate\Session\Middleware\StartSession::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class, \App\Http\Middleware\MarkOfflineCacheable::class];
Route::get('/manifest.webmanifest', [Controllers\PwaController::class, 'manifest'])->name('pwa.manifest')->withoutMiddleware($stateless);
Route::get('/sw.js', [Controllers\PwaController::class, 'worker'])->name('pwa.worker')->withoutMiddleware($stateless);
Route::get('/offline', [Controllers\PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/pwa/splash/{size}.png', [Controllers\PwaController::class, 'splash'])->name('pwa.splash')->middleware('throttle:60,1')->where('size', '[0-9]{3,4}x[0-9]{3,4}');

Route::get('/favicon.ico', fn () => redirect(app(\App\Services\Branding\BrandingService::class)->iconUrl('favicon-48'), 302)->header('Cache-Control', 'public, max-age=86400'))->name('favicon');
Route::get('/robots.txt', [Controllers\SitemapController::class, 'robots'])->name('robots');
Route::get('/feed', [Controllers\SitemapController::class, 'feed'])->name('feed');

// Web cron fallback for hosts without cron access
Route::get('/cron/{token}', [Controllers\CronController::class, 'run'])->name('cron')->middleware('throttle:10,1');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [Auth\LoginController::class, 'show'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [Auth\RegisterController::class, 'show'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'register'])->middleware('throttle:forms');
    Route::get('/forgot-password', [Auth\PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordController::class, 'email'])->name('password.email')->middleware('throttle:forms');
    Route::get('/reset-password/{token}', [Auth\PasswordController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordController::class, 'update'])->name('password.update')->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [Auth\LoginController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [Auth\VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [Auth\VerificationController::class, 'verify'])->name('verification.verify')->middleware(['signed', 'throttle:6,1']);
    Route::post('/email/verification-notification', [Auth\VerificationController::class, 'send'])->name('verification.send')->middleware('throttle:6,1');

    Route::prefix('account')->name('account.')->controller(Controllers\AccountController::class)->group(function () {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('/profile', 'profile')->name('profile');
        Route::put('/profile', 'updateProfile')->name('profile.update');
        Route::put('/password', 'updatePassword')->name('password.update');
        Route::get('/export', 'export')->name('export');
        Route::delete('/', 'destroy')->name('destroy');
        Route::post('/avatar', [Controllers\AvatarController::class, 'store'])->name('avatar.store')->middleware('throttle:10,1');
        Route::delete('/avatar', [Controllers\AvatarController::class, 'destroy'])->name('avatar.destroy')->middleware('throttle:10,1');
        Route::post('/bookmarks/{type}/{id}', 'toggleBookmark')->name('bookmark')->where('type', 'case|article|video|question');
    });

    // Case Consultation Center: the member's cases, the reviewer workspace and case documents.
    Route::get('/account/confirm-password', [Auth\PasswordController::class, 'confirmForm'])->name('password.confirm');
    Route::post('/account/confirm-password', [Auth\PasswordController::class, 'confirm'])->name('password.confirm.store')->middleware('throttle:6,1');
    Route::middleware('consultations')->prefix('account')->group(function () {
        Route::prefix('consultations')->name('account.consultations.')->controller(Controllers\ConsultationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->name('store')->middleware('throttle:10,1');
            Route::get('/{consultation}', 'show')->name('show');
            Route::put('/{consultation}', 'update')->name('update')->middleware('throttle:30,1');
            Route::post('/{consultation}/messages', 'message')->name('message')->middleware('throttle:20,1');
            Route::post('/{consultation}/withdraw', 'withdraw')->name('withdraw');
            Route::post('/{consultation}/resolve', 'resolve')->name('resolve');
            Route::post('/{consultation}/reopen', 'reopen')->name('reopen');
            Route::delete('/{consultation}', 'destroy')->name('destroy');
        });
        Route::prefix('consultations/{consultation}')->name('account.consultations.')->controller(Controllers\ConsultationFileController::class)->group(function () {
            Route::post('/uploads', 'start')->name('uploads.start')->middleware('throttle:60,1');
            Route::post('/uploads/{upload}', 'chunk')->name('uploads.chunk')->middleware('throttle:600,1');
            Route::post('/uploads/{upload}/complete', 'complete')->name('uploads.complete')->middleware('throttle:60,1');
            Route::delete('/uploads/{upload}', 'cancel')->name('uploads.cancel');
            Route::get('/files/{file}', 'show')->name('files.show')->middleware('throttle:120,1');
            Route::get('/files/{file}/preview', 'preview')->name('files.preview')->middleware('throttle:600,1');
            Route::delete('/files/{file}', 'destroy')->name('files.destroy');
        });
        Route::prefix('review')->name('account.review.')->middleware('password.confirm')->controller(Controllers\ConsultationReviewController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{consultation}', 'show')->name('show');
            Route::post('/{consultation}/claim', 'claim')->name('claim');
            Route::post('/{consultation}/answer', 'answer')->name('answer');
            Route::post('/{consultation}/request-information', 'requestInformation')->name('request');
            Route::post('/{consultation}/note', 'note')->name('note');
            Route::post('/{consultation}/transfer', 'transfer')->name('transfer');
            Route::post('/{consultation}/close', 'close')->name('close');
        });
    });

    // Learning
    Route::post('/courses/{slug}/enroll', [Controllers\CourseController::class, 'enroll'])->name('courses.enroll');
    Route::post('/courses/{slug}/lessons/{lesson}/complete', [Controllers\CourseController::class, 'complete'])->name('courses.complete');
    Route::post('/webinars/{slug}/register', [Controllers\WebinarController::class, 'register'])->name('webinars.register')->middleware('throttle:forms');
    Route::post('/webinars/{slug}/cancel', [Controllers\WebinarController::class, 'cancel'])->name('webinars.cancel');
    Route::get('/webinars/{slug}/join', [Controllers\WebinarController::class, 'join'])->name('webinars.join');

    // Payments (Stripe Checkout)
    Route::prefix('checkout')->name('checkout.')->controller(Controllers\CheckoutController::class)->group(function () {
        Route::post('/membership/{plan:slug}', 'membership')->name('membership')->middleware('throttle:10,1');
        Route::post('/course/{slug}', 'course')->name('course')->middleware('throttle:10,1');
        Route::post('/webinar/{slug}', 'webinar')->name('webinar')->middleware('throttle:10,1');
        Route::get('/success', 'success')->name('success');
        Route::get('/cancel', 'cancel')->name('cancel');
    });
    Route::get('/account/billing', [Controllers\AccountController::class, 'billing'])->name('account.billing');
    Route::post('/account/billing/portal', [Controllers\CheckoutController::class, 'portal'])->name('account.billing.portal')->middleware('throttle:10,1');

    // Dashboard language (the public website always stays in English)
    Route::get('/'.config('cms.admin_path').'/locale/{locale}', function (\Illuminate\Http\Request $request, string $locale) {
        $locale = \App\Support\AdminLocale::valid($locale) ?? abort(404);
        // A link on another website must not change the dashboard language.
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $request->user()->forceFill(['admin_locale' => $locale])->saveQuietly();
        $back = url()->previous();

        return redirect(str_starts_with($back, url(config('cms.admin_path'))) ? $back : url(config('cms.admin_path')))
            ->withCookie(cookie()->forever(\App\Support\AdminLocale::COOKIE, $locale));
    })->middleware('staff')->name('admin.locale');

    // Staff previews of drafts and the live page-builder canvas
    Route::middleware('staff')->prefix('_preview')->name('preview.')->controller(Controllers\PreviewController::class)->group(function () {
        Route::get('/builder/{token}', 'builder')->name('builder');
        Route::get('/popup/{popup}', 'popup')->name('popup');
        Route::get('/{type}/{id}', 'show')->name('show')->where('type', 'case|article|video|page|exam_topic|topic|question|course|webinar|gallery');
    });
});

// CMS pages (must stay last)
Route::get('/{slug}', [Controllers\PageController::class, 'show'])
    ->where('slug', '^(?!'.preg_quote(config('cms.admin_path'), '/').'|livewire|filament|install|_preview|media|build|storage|account|cron|checkout|stripe)[a-z0-9]+(?:-[a-z0-9]+)*$')
    ->name('page.show');
