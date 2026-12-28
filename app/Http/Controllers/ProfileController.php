<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AccessRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Live-access records name who asked, approved, worked and ended each session and are
        // never deleted, so neither is anyone they name. Disabling keeps the name and blocks login.
        $named = AccessRequest::where(fn ($q) => $q->where('requested_by_user_id', $user->id)->orWhere('technician_user_id', $user->id)
            ->orWhere('approver_user_id', $user->id)->orWhere('ended_by_user_id', $user->id))->exists();
        if ($named) {
            return back()->withErrors(['account' => 'Your account is named in live-access records, which are kept for the audit trail. To close the account, ask an admin to disable it.'], 'userDeletion');
        }

        // Without another account that can manage users, nobody could add or fix accounts from the app.
        if ($user->hasPermission('users.manage')) {
            $others = \App\Models\User::whereKeyNot($user->id)->get()
                ->filter(fn ($other) => ! $other->isDisabled() && $other->hasPermission('users.manage'));
            if ($others->isEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'password' => 'You are the only account that can manage users. Give another account that access first.',
                ])->errorBag('userDeletion');
            }
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
