<?php

namespace App\Http\Controllers\Auth;

use App\Booking;
use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationMail;
use App\Role;
use App\User;
use App\Verification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WebController extends Controller
{

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function index()
    {
        return view('welcome');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function newHome(Request $request)
    {
        if (Auth::check()) {
            if (Auth::user()->hasRole("owner")) {
                return redirect('/owner/dashboard');
            } elseif (Auth::user()->hasRole("admin")) {
                return redirect('/admin/dashboard');
            }
        }

        $modal = $request->modal;
        // dd("ok");
        // Booked listings ranked by stays: one grouped query, cached ten minutes.
        // Loading every booking row into PHP here made the home page take six seconds.
        $counts = \Illuminate\Support\Facades\Cache::remember('home.booked-listings', 600, fn () =>
            Booking::where('status', '>=', 5)->selectRaw('listing_id, COUNT(*) AS c')->groupBy('listing_id')->orderByDesc('c')->pluck('c', 'listing_id')->all());
        $listingIdsCount = count($counts);
        $listingIds = array_map(fn ($c) => array_fill(0, (int) $c, null), array_slice($counts, 0, 10, true));
        if (!empty($request->alert)) {
            \Session::put('error', $request->alert);
        }
        return view('auth.newTheme.homepage', compact('listingIds', 'modal', 'listingIdsCount'));
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function newHomeNew(Request $request)
    {
        if (Auth::check()) {
            if (Auth::user()->hasRole("owner")) {
                return redirect('/owner/dashboard');
            } elseif (Auth::user()->hasRole("admin")) {
                return redirect('/admin/dashboard');
            }
        }

        $modal = $request->modal;
        // dd("ok");
        // Booked listings ranked by stays: one grouped query, cached ten minutes.
        // Loading every booking row into PHP here made the home page take six seconds.
        $counts = \Illuminate\Support\Facades\Cache::remember('home.booked-listings', 600, fn () =>
            Booking::where('status', '>=', 5)->selectRaw('listing_id, COUNT(*) AS c')->groupBy('listing_id')->orderByDesc('c')->pluck('c', 'listing_id')->all());
        $listingIdsCount = count($counts);
        $listingIds = array_map(fn ($c) => array_fill(0, (int) $c, null), array_slice($counts, 0, 10, true));
        if (!empty($request->alert)) {
            \Session::put('error', $request->alert);
        }
        $featuredListings = \App\Listing::where('status', 1)->limit(6)->get();
        return view('v2.pages.home', compact('listingIds', 'modal', 'listingIdsCount', 'featuredListings'));
    }
    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function newHomepage()
    {
        return view('auth.newTheme.homepage');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function HomeAbout()
    {
        return view('v2.pages.about');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function HomeService()
    {
        return view('auth.newTheme.service');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function HomeDesigns()
    {
        return view('auth.newTheme.design23');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function contact()
    {
        return view('v2.pages.contact');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function contactStore(Request $request)
    {
        if ($request->filled('website_url')) { return back(); } // honeypot: real visitors never see this field
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|email',
            'phone' => 'required',
            'message' => 'required',
        ]);

        if ($validator->fails()) {
            return redirect('/contact')
                ->withErrors($validator)
                ->withInput();
        }

        $data = $request->only('name', 'phone', 'email', 'message');
        // A bot's post is kept for the record, marked spam, and never emailed; the bot sees the usual thank-you.
        $spam = \App\Support\FormGuard::reason($request, 'contact_messages', (string) $data['message'], (string) $data['name'], (string) $data['email']);
        // Saved first, then emailed to the office with reply-to set to the sender.
        \Illuminate\Support\Facades\DB::table('contact_messages')->insert($data + ['ip' => $request->ip(), 'spam' => $spam !== null, 'spam_reason' => $spam, 'created_at' => now(), 'updated_at' => now()]);
        if ($spam !== null) {
            return back()->with("success", "Message sent. We reply within one working day.");
        }
        try {
            \Illuminate\Support\Facades\Mail::raw(
                "New message from the homemoka.com contact form\n\nName:    {$data['name']}\nEmail:   {$data['email']}\nPhone:   {$data['phone']}\n\nMessage:\n{$data['message']}\n\nReceived " . now()->format('d M Y H:i') . ". Reply to this email to answer them.",
                fn ($m) => $m->to('hello@homemoka.com')->replyTo($data['email'], $data['name'])->subject('Website enquiry from ' . $data['name'])
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Contact email not sent: ' . $e->getMessage(), ['name' => $data['name']]);
        }
        // Acknowledge the sender (Sam, 27 Nov 2026). A post marked spam never reaches this line.
        if (\App\Support\FormGuard::allowAck($request, (string) $data['email'])) {
            try {
                \Illuminate\Support\Facades\Mail::to($data['email'])->send(new \App\Mail\EnquiryReceived('contact', (string) $data['name'], ['hello@homemoka.com']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Contact acknowledgement not sent: ' . $e->getMessage());
            }
        }

        return back()->with("success", "Message sent. We reply within one working day.");
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function subscribe(Request $request)
    {
        if ($request->filled('website_url')) { return back(); } // honeypot: real visitors never see this field
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:150',
        ]);

        if ($validator->fails()) {
            return redirect('/')
                ->withErrors($validator)
                ->withInput();
        }

        // A bot is thanked and not saved: sign-ups go into the guest newsletter list (Sam, 27 Nov 2026).
        if (\App\Support\FormGuard::quickBot($request)) {
            return back()->with("success", "Subscribed successfully!");
        }
        $exist = DB::table('subscribe')->where('email', $request->email)->first();
        if (!empty($exist)) {
            return back()->with("error", "You are subscribed before!");
        }
        // A run of sign-ups (4 Dec 2026: 115 strangers' addresses from one network) is kept for the record,
        // marked spam, left out of the newsletter list and never emailed to the office.
        $why = \App\Support\FormGuard::flood($request, 'subscribe', 2, 3, 6);
        $now = Carbon::now();
        $row = ['email' => $request->email, 'created_at' => $now, 'updated_at' => $now];
        if (\Illuminate\Support\Facades\Schema::hasColumn('subscribe', 'spam')) {
            $row += ['ip' => mb_substr((string) $request->ip(), 0, 45), 'spam' => $why !== null, 'spam_reason' => $why ? mb_substr($why, 0, 120) : null];
        } elseif ($why !== null) {
            return back()->with("success", "Subscribed successfully!");
        }
        DB::table('subscribe')->insert($row);
        if ($why !== null) {
            return back()->with("success", "Subscribed successfully!");
        }
        // Tell the office; the subscriber is saved either way.
        try {
            $total = DB::table('subscribe')->count();
            \Illuminate\Support\Facades\Mail::raw(
                "New newsletter subscriber on homemoka.com\n\nEmail: {$request->email}\nWhen:  " . now()->format('d M Y H:i') . "\nTotal subscribers: {$total}\n\nThe full list is under Admin > Subscribers.",
                fn ($m) => $m->to('hello@homemoka.com')->subject('New subscriber: ' . $request->email)
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Subscriber email not sent: ' . $e->getMessage());
        }
        return back()->with("success", "Subscribed successfully!");
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function login()
    {
        return redirect('/?modal=login');
        return view('auth.login');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function loginStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return redirect('/?modal=login')
                ->withErrors($validator)
                ->withInput();
        }

        $users = User::where('email', $request->email)->get();
        // dd(count($users), empty($users));
        if (count($users) == 0) {
            $users = User::where('phone', $request->email)->get();
            if (count($users) == 0) {
                return back()->with('error', "Email address or password is wrong!");
            }
        }
        foreach ($users as $user) {
            if (Hash::check($request->password, $user->password)) {

                if ($user->status == 6) {
                    return back()->with('error', "Your account is blocked, please contact support team for more information!");
                }

                if ($user->status == 2) {
                    return back()->with('error', "Your account is not activated, please check your email and click on verification link!");
                }

                if (Hash::check($request->password, $user->password)) {
                    Auth::login($user);
                    if ($user->hasRole("user") === true) {
                        return back();
                        return redirect('/user/dashboard');
                    } elseif ($user->hasRole("owner") === true) {
                        return redirect('/owner/dashboard');
                    } elseif ($user->hasRole("admin") === true) {
                        return redirect('/admin/dashboard');
                    }
                    Auth::guard()->logout();
                    $request->session()->invalidate();
                    return redirect('/?modal=login');
                }
            }
        }
        return back()->with("error", "Email or password is wrong!");
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function loginStoreNew(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return redirect('/?modal=login')
                ->withErrors($validator)
                ->withInput();
        }

        $user = User::where('email', $request->email)->first();
        if (empty($user)) {
            $user = User::where('phone', $request->email)->first();
            if (empty($user)) {
                return back()->with('error', "Email address or password is wrong!");
            }
        }
        if ($user->status == 6) {
            return back()->with('error', "Your account is blocked, please contact support team for more information!");
        }

        if ($user->status == 2) {
            return back()->with('error', "Your account is not activated, please check your email and click on verification link!");
        }

        if (Hash::check($request->password, $user->password)) {
            Auth::login($user);
            if ($user->hasRole("user") === true) {
                return back();
                return redirect('/user/dashboard');
            } elseif ($user->hasRole("owner") === true) {
                return redirect('/owner/dashboard');
            } elseif ($user->hasRole("admin") === true) {
                return redirect('/admin/dashboard');
            }
            Auth::guard()->logout();
            $request->session()->invalidate();
            return redirect('/?modal=login');
        }
        return back()->with("error", "Email or password is wrong!");
    }
    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function register()
    {
        return redirect('/?modal=register');
        return view('auth.register');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function registerStore(Request $request)
    {
        $regData = $request->only('name', 'email', 'phone', 'country_code');
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150',
            'phone' => 'required|numeric',
            'country_code' => 'required|numeric',
            'password' => 'required|string|max:120',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $exist = User::where([['email', $request->email], ['ezee_tmp', 0]])->first();
        if (!empty($exist)) {
            return back()->with('error', "This email address is registered before!");
        }

        if (substr($request->phone, 0, 1) == '0') {
            $regData['phone'] = substr($request->phone, 1);
        }
        $phone = $regData['country_code'] . $regData['phone'];
        $exist = User::where([['phone', $phone], ['ezee_tmp', 0]])->first();
        if (!empty($exist)) {
            return back()->with('error', "This phone number is registered before!");
        }

        //this status should be 2 if need email send verification code
        $regData['status'] = 2;
        $regData['password'] = Hash::make($request->password);

        $user = User::where([['email', $request->email], ['ezee_tmp', 1]])->orWhere([['phone', $phone], ['ezee_tmp', 1]])->first();
        if (empty($user)) {
            $user = User::create($regData);
            $role = Role::find(2);
            $user->attachRole($role);
        } else {
            $user->update($regData);
        }

        $email = $request->email;
        $code = Str::random(40);
        Verification::create(['user_id' => $user->id, 'user' => $email, 'code' => $code, 'last_try' => Carbon::now(), 'tries' => 1]);
        $data22['code'] = $code;
        $data22['name'] = $request->name;
        Mail::to($email)->queue(new EmailVerificationMail($data22));
        return back()->with("success", "You are registered successfully. Please check your email at INBOX MAIL or SPAM MAIL to click on the verification link to activate your account.");
        //              Auth::login($user);
        return redirect('/user/dashboard');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function registerOwnerStore(Request $request)
    {
        $regData = $request->only('name', 'email', 'phone', 'address', 'country_code');
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150',
            'phone' => 'required|numeric',
            'country_code' => 'required|numeric',
            'password' => 'required|string|max:120',
            'address' => 'required|string|max:250',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $exist = User::where('email', $request->email)->first();
        if (!empty($exist)) {
            return back()->with('error', "This email address is registered before!");
        }

        if (substr($request->phone, 0, 1) == '0') {
            $regData['phone'] = substr($request->phone, 1);
        }
        $phone = $regData['country_code'] . $regData['phone'];
        $exist = User::where('phone', $phone)->first();
        if (!empty($exist)) {
            return back()->with('error', "This phone number is registered before!");
        }

        //this status should be 2 if need email send verification code
        $regData['status'] = 2;
        $regData['password'] = Hash::make($request->password);
        $user = User::create($regData);

        $role = Role::find(3);
        $user->attachRole($role);
        $email = $request->email;
        $code = Str::random(40);
        Verification::create(['user_id' => $user->id, 'user' => $email, 'code' => $code, 'last_try' => Carbon::now(), 'tries' => 1]);
        $data22['code'] = $code;
        $data22['name'] = $request->name;
        Mail::to($email)->queue(new EmailVerificationMail($data22));
        return back()->with("success", "You are registered successfully. Please check your email at INBOX MAIL or SPAM MAIL to click on the verification link to activate your account.");
        //        Auth::login($user);
        return redirect('/user/dashboard');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function verificationCode($code)
    {
        $verify = Verification::where('code', $code)->first();
        if (empty($verify)) {
            return redirect('/')->with('error', "The link is expired, please contact support team for help!");
        }
        $user = User::find($verify->user_id);
        if (empty($user)) {
            return redirect('/')->with('error', "Invalid code!");
        }
        if ($user->status != 2) {
            return redirect('/')->with('error', "Your account is verified already!");
        }
        $user->update(['status' => 1]);
        return redirect('/')->with("success", "Your email address is verified and your account is active now, please login using below form!");
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function policy()
    {
        return view('v2.pages.policy');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function terms()
    {
        return view('v2.pages.terms');
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Routing\Redirector
     */
    public function logout(Request $request)
    {
        Auth::guard()->logout();
        $request->session()->invalidate();

        return redirect('/');
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Routing\Redirector
     */
    public function logouts(Request $request)
    {
        Auth::guard()->logout();
        $request->session()->invalidate();

        return redirect('/homepage');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    /** Solutions index: one landing page per audience and service (config/solutions.php). */
    public function solutions()
    {
        return view('v2.pages.solutions', ['pages' => config('solutions.pages', [])]);
    }

    public function solution(string $slug)
    {
        $pages = collect(config('solutions.pages', []));
        $page  = $pages->firstWhere('slug', $slug);
        abort_unless($page, 404);

        return view('v2.pages.solution', ['page' => $page, 'all' => $pages]);
    }

    public function newAbout()
    {

        return view('auth.newTheme.about');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function listProperty()
    {
        return view('auth.newTheme.listProperty');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function estimate()
    {
        return view('auth.newTheme.estimate');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function consultation()
    {
        return view('auth.newTheme.consultation');
    }

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function confirm(Request $request)
    {
        $modal1 = $request->modal1;
        $modal2 = $request->modal2;
        return view('auth.newTheme.confirm', compact('modal1', 'modal2'));
    }

    public function getEstimate()
    {
        return view('v2.pages.estimate');
    }

    public function submitEstimate(Request $request)
    {
        if ($request->filled('website_url')) { return back(); } // honeypot: real visitors never see this field
        $request->validate([
            'name'    => 'required|string|max:255',
            'email'   => 'required|email|max:150',
            'phone'   => 'required',
            'address' => 'required|string|max:250',
            'bedroom' => 'required',
            'type'    => 'required',
        ]);
        $data = $request->only('name', 'email', 'phone', 'address', 'bedroom', 'type');
        // A repeat of the same enquiry within ten minutes (double-taps, refreshes) is thanked but not stored or emailed again.
        $phoneDigits = preg_replace('/\D+/', '', (string) $data['phone']);
        $recent = \App\OtherModel\PropertyEstimate::where('created_at', '>=', now()->subMinutes(10))
            ->where(function ($q) use ($data, $phoneDigits) {
                $q->where('email', $data['email']);
                if (strlen($phoneDigits) >= 8) { $q->orWhere('phone', 'like', '%' . substr($phoneDigits, -8)); }
            })->exists();
        if ($recent) {
            return back()->with('success', 'Thank you! We already have your request and will contact you shortly.');
        }
        // More than three requests from one address, or five from one network, in a day is a run (4 Dec 2026):
        // thanked like anyone else, not stored and not emailed.
        if (\App\Support\FormGuard::flood($request, 'estimate', 3, 5) !== null) {
            return back()->with('success', 'Thank you! We will contact you shortly.');
        }
        \App\OtherModel\PropertyEstimate::create($data);
        // The enquiry is saved first; the email is best-effort so the owner never sees a failure.
        try {
            \Illuminate\Support\Facades\Mail::to(config('moka.owner_enquiry_to', ['hello@homemoka.com']))->send(new \App\Mail\EstimateRequested($data));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Estimate email not sent: ' . $e->getMessage(), ['name' => $data['name'] ?? null]);
        }
        // Acknowledge the owner (Sam, 27 Nov 2026): only when the post looks human and within the daily cap,
        // so the form cannot be used to send our email to strangers. Best-effort, like the office email.
        if (\App\Support\FormGuard::human($request, $data['name'] . ' ' . $data['address']) && \App\Support\FormGuard::allowAck($request, (string) $data['email'])) {
            try {
                \Illuminate\Support\Facades\Mail::to($data['email'])->send(new \App\Mail\EnquiryReceived('estimate', (string) $data['name'], (array) config('moka.owner_enquiry_to', ['hello@homemoka.com'])));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Estimate acknowledgement not sent: ' . $e->getMessage());
            }
        }
        return back()->with('success', 'Thank you! We will contact you shortly.');
    }

    public function locationSearch(Request $request)
    {
        $query = $request->get('q', '');
        $listings = \App\Listing::where('status', 1)
            ->when($query, function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('address', 'like', "%{$query}%");
            })
            ->with(['amenities', 'images', 'zones'])
            ->paginate(12);
        $selectedZone = $query;
        $checkIn  = $request->get('check_in', '');
        $checkOut = $request->get('check_out', '');
        $guestNo  = $request->get('guests', 1);
        return view('v2.pages.property-search', compact('listings', 'query', 'selectedZone', 'checkIn', 'checkOut', 'guestNo'));
    }

    public function propertyDetail($key)
    {
        $listing = \App\Listing::where(function ($q) use ($key) {
            $q->where('key', $key)->orWhere('name', $key);
        })->where('status', 1)
          ->with(['amenities', 'details', 'images', 'reviews', 'zones'])
          ->firstOrFail();

        $similar = \App\Listing::where('status', 1)
            ->where('id', '!=', $listing->id)
            ->with(['images', 'zones'])
            ->inRandomOrder()
            ->limit(3)
            ->get();

        return view('v2.pages.property-detail', compact('listing', 'similar'));
    }
}
