<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // The first page in the user's menu: the dashboard for anyone who may open it.
        $home = Navigation::items()[0]['route'] ?? 'profile.edit';

        // The app's bare address leads to the dashboard. Someone who may not open it goes to
        // their own first page instead of a 403.
        if ($home !== 'dashboard' && $request->session()->get('url.intended') === route('dashboard')) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(route($home, absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
