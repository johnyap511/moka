<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest');
    }

    public function showRegistrationForm()
    {
        return view('v2.pages.register');
    }

    public function register(Request $request)
    {
        // 2 to 4 Dec 2026: a bot created 108 accounts named "Test" here; the form had no guard at all.
        // Hidden field filled, no page token, or sent under three seconds after the page loaded: a bot.
        // A post from a page without the token or the "I am human" box (an old pop-up) goes to the register page, which has both.
        $to = fn () => str_contains((string) url()->previous(), '/register') ? back() : redirect('/register');
        if (\App\Support\FormGuard::quickBot($request)) {
            return $to()->withErrors(['email' => 'Please try again.'])->onlyInput('name', 'email');
        }
        if (! \App\Support\Turnstile::passes($request)) {
            return $to()->withErrors(['email' => \App\Support\Turnstile::MESSAGE])->onlyInput('name', 'email');
        }
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // A person opens one account. Three from one address, five from one network or fifteen in an hour is a run.
        if (\App\Support\FormGuard::flood($request, 'register', 3, 5, 15) !== null) {
            return back()->withErrors(['email' => 'We could not create the account just now. Please try again later, or WhatsApp us on +603 6789 2288.'])->onlyInput('name', 'email');
        }

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'status'   => 1,
        ]);

        $userRole = \App\Role::where('name', 'user')->first();
        if ($userRole) {
            $user->attachRole($userRole);
        }

        Auth::login($user);
        return redirect('/home');
    }
}
