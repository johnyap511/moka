<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| MOKA Web Routes
|--------------------------------------------------------------------------
*/

/* ── SEO ─────────────────────────────────────────────────────────── */
// Both are served by the app rather than as files in public/: the sitemap
// enumerates live listings, and robots.txt must differ outside production so a
// staging copy of the site is not indexed alongside it.
Route::get('/sitemap.xml', 'SitemapController@index')->name('sitemap');
Route::get('/robots.txt',  'RobotsController')->name('robots');
Route::get('/llms.txt',    'LlmsController')->name('llms');
Route::get('/llms-full.txt', 'LlmsController')->name('llms.full');
Route::get('/' . config('seo.indexnow_key', 'no-indexnow-key') . '.txt', fn () => response(config('seo.indexnow_key'))->header('Content-Type', 'text/plain'));

/* ── Blog ────────────────────────────────────────────────────────── */
Route::get('/blog',         'BlogController@index')->name('blog.index');
Route::get('/blog/{slug}',  'BlogController@show')->name('blog.show');

Route::middleware('lang')->group(function () {

    /* ── Public Pages ───────────────────────────────────────────────── */
    Route::get('/',             'Auth\WebController@newHome');
    Route::get('/homepage',     fn () => redirect('/', 301)); // one homepage address for search engines
    Route::get('/about',        'Auth\WebController@newAbout');
    Route::get('/solutions',        'Auth\WebController@solutions');
    Route::get('/solutions/preview', fn () => redirect('/solutions', 301));
    // MOKA does not manage units in Penang or Johor (Sam, 16 Nov 2026): the two city pages are gone.
    Route::redirect('/solutions/airbnb-management-penang', '/solutions/airbnb-management-malaysia', 301);
    Route::redirect('/solutions/airbnb-management-johor-bahru', '/solutions/airbnb-management-malaysia', 301);
    Route::get('/solutions/{slug}', 'Auth\WebController@solution')->where('slug', '[a-z0-9-]+');
    // The old site's paths that Google still links to (Sep 2026): send them to the closest page, permanently.
    foreach (['/properties' => '/solutions/short-term-rental-management', '/property' => '/solutions/short-term-rental-management', '/listings' => '/solutions/short-term-rental-management', '/short-stay-listing' => '/solutions/short-term-rental-management', '/short-stay' => '/solutions/short-term-rental-management', '/rent' => '/solutions/monthly-rental', '/hosts' => '/get/estimate', '/host' => '/get/estimate', '/services' => '/service', '/faq' => '/service', '/menu' => '/'] as $from => $to) {
        Route::redirect($from, $to, 301);
    }
    // Old-site URLs still in Google's index (Sep 2026): guest listing pages live on staymoka.com now.
    foreach (['/properties/short' => '/solutions/short-term-rental-management', '/list/property' => '/get/estimate', '/new/about' => '/about', '/new/home' => '/', '/new/services' => '/service', '/new/designs' => '/designs', '/new/contact' => '/contact', '/new/blog' => '/blog'] as $from => $to) {
        Route::redirect($from, $to, 301);
    }
    Route::redirect('/get/consultation', '/get/estimate', 301);
    Route::redirect('/properties/long', '/solutions/monthly-rental', 301);
    Route::get('/property/popular', fn () => redirect('https://staymoka.com/', 301));
    Route::get('/property/detail/{key}', fn () => redirect('https://staymoka.com/', 301));
    Route::get('/new/{any}', fn () => redirect('/', 301))->where('any', '.*');
    Route::get('/service',      'Auth\WebController@HomeService');
    Route::get('/designs',      'Auth\WebController@HomeDesigns');
    Route::get('/get/estimate', 'Auth\WebController@estimate');
    Route::post('/estimate',    'Auth\WebController@submitEstimate')->name('estimate.submit')->middleware('throttle:10,1');
    Route::get('/language/{lang}', 'Auth\HomeController@setLanguage');

    /* ── Public Info Pages ──────────────────────────────────────────── */
    Route::get('/careers',         'CareersController@index');
    Route::post('/careers',        'CareersController@store')->middleware('throttle:10,1');
    Route::get('/careers/{slug}',  'CareersController@role')->where('slug', '[a-z0-9-]+');
    Route::redirect('/career', '/careers', 301);
    Route::redirect('/jobs', '/careers', 301);
    Route::get('/contact',         'Auth\WebController@contact');
    Route::post('/contact',        'Auth\WebController@contactStore')->middleware('throttle:10,1');
    Route::get('/policy',          'Auth\WebController@policy');
    Route::get('/terms',           'Auth\WebController@terms');
    Route::post('/subscribe',      'Auth\WebController@subscribe')->middleware('throttle:10,1');
    // An admin page on a public address: staff only, like everything under /admin (25 Nov 2026).
    Route::get('/announcement',    'Admin\OwnerController@announcement')->middleware(['auth', 'role:admin', 'admin.active']);

    /* ── Deposit refund portal: guest form behind a 48-hour link (11 Oct 2026) ── */
    Route::get('/refund/thank-you', 'RefundController@thanks')->name('refund.thanks');
    Route::get('/refund/{token}',   'RefundController@show')->name('refund.show')->where('token', '[a-z0-9]{10,40}')->middleware('throttle:refund-form');
    Route::post('/refund/{token}',  'RefundController@store')->name('refund.store')->where('token', '[a-z0-9]{10,40}')->middleware('throttle:refund-submit');

    /* ── Guest loyalty card: a private link, no login (29 Nov 2026) ── */
    Route::get('/card/{token}',                 'LoyaltyCardController@show')->name('loyalty.card')->where('token', '[a-z0-9]{32}')->middleware('throttle:loyalty-card');
    Route::get('/card/{token}/app.webmanifest', 'LoyaltyCardController@manifest')->where('token', '[a-z0-9]{32}')->middleware('throttle:loyalty-card');

    /* ── Property Search & Detail ───────────────────────────────────── */
    // Booking engine retired (8 Sep 2026): bookings are taken on staymoka.com. The code stays; the routes send visitors there.
    Route::get('/location/search', fn () => redirect('https://staymoka.com/', 301))->name('search');
    Route::get('/listing/{key}',   fn () => redirect('https://staymoka.com/', 301))->name('listing.detail');

    /* ── Payment ─────────────────────────────────────────────────────── */
    Route::get('/payment/redirect',   'User\PaymentController@paymentRedirect');
    Route::post('/payment/callback',  'User\PaymentController@paymentCallback');

    /* ── Email Verification ──────────────────────────────────────────── */
    Route::get('/register/{code}/activation', 'Auth\WebController@verificationCode');

    /* ── Authentication ─────────────────────────────────────────────── */
    Route::middleware('guest')->group(function () {
        // The old site's sign-in address, still saved in owners' phones:
        // /home?modal=login. Signed-in visitors go to their own dashboard,
        // everyone else to the login page.
        Route::get('/home', function () {
            if (auth()->check()) {
                $u = auth()->user();
                return redirect($u->hasRole('admin') ? '/admin/dashboard' : ($u->hasRole('owner') ? '/owner/dashboard' : '/home/dashboard'));
            }
            if (request('source') === 'app') { return redirect('/login?app=1'); }
            if (request()->has('modal')) { return redirect('/login'); }
            return redirect('/', 301); // for everyone else /home is the old homepage address
        });
        Route::get('/login',               'Auth\LoginController@showLoginForm')->name('login');
        Route::post('/login',              'Auth\LoginController@login')->middleware('throttle:10,1');
        Route::get('/register',            'Auth\RegisterController@showRegistrationForm')->name('register');
        Route::post('/register',           'Auth\RegisterController@register')->middleware('throttle:6,1');
        Route::get('/password/reset',      'Auth\ForgotPasswordController@showLinkRequestForm')->name('password.request');
        Route::post('/password/email',     'Auth\ForgotPasswordController@sendResetLinkEmail')->name('password.email')->middleware('throttle:5,1');
        Route::get('/password/reset/{token}', 'Auth\ResetPasswordController@showResetForm')->name('password.reset');
        Route::post('/password/reset',     'Auth\ResetPasswordController@reset')->name('password.update');
    });

    Route::post('/logout', 'Auth\WebController@logout')->name('logout');
    Route::get('/logout',  'Auth\WebController@logout');

    /* ── Admin Panel ─────────────────────────────────────────────────── */
    Route::prefix('admin')->middleware(['auth', 'role:admin', 'admin.active'])->group(function () {
        require base_path('routes/routes/admin.php');
    });

    /* ── Owner Panel ─────────────────────────────────────────────────── */
    Route::prefix('owner')->middleware(['auth', 'role:owner'])->group(function () {
        require base_path('routes/routes/owner.php');
    });

    /* ── User (Guest Booker) Panel ───────────────────────────────────── */
    Route::prefix('home')->middleware(['auth', 'role:user'])->group(function () {
        require base_path('routes/routes/user.php');
    });

});
