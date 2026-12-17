<?php

namespace App\Http\Controllers;

use App\Services\Staff\StaffLoginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Signed-in user: see and change their own sign-in details (username and
 * password). Also where people with a temporary password are sent first.
 */
class AccountLoginController extends Controller
{
    public function edit(Request $request)
    {
        return view('account.login-details', [
            'pagetitle' => 'Login Details',
            'user'      => $request->user(),
            'forced'    => (bool) ($request->user()->must_change_password ?? false),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $forced = (bool) ($user->must_change_password ?? false);

        $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        $request->validate([
            'username'         => StaffLoginService::usernameRules($user->id),
            'current_password' => $forced ? 'nullable' : 'required|current_password',
            'password'         => [$forced ? 'required' : 'nullable', 'confirmed', Password::min(8)->letters()->numbers()],
        ], StaffLoginService::usernameMessages() + [
            'current_password.required'         => 'Enter your current password to save changes.',
            'current_password.current_password' => 'Your current password is not correct.',
        ]);

        $upd = ['username' => $request->input('username')];
        if ($request->filled('password')) {
            if (Hash::check($request->password, $user->password)) {
                return back()->withErrors(['password' => 'Your new password must be different from your current one.'])->withInput();
            }
            $upd['password'] = Hash::make($request->password);
            $upd['must_change_password'] = false;
        }
        $user->forceFill($upd)->save();

        // Sign out other browsers that still use the old password.
        if (isset($upd['password'])) {
            try { auth()->logoutOtherDevices($request->password); } catch (\Throwable $e) {}
        }

        if ($forced) {
            $home = $user->hasRole('Parent') && !$user->can('dashboard') && \Illuminate\Support\Facades\Route::has('parent.dashboard') ? 'parent.dashboard' : 'dashboard';
            return redirect()->route($home)->with('success', 'Your login details are saved.');
        }
        return back()->with('success', isset($upd['password']) ? 'Login details and password saved.' : 'Login details saved.');
    }
}
