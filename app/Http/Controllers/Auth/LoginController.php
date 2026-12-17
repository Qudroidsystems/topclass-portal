<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    protected $redirectTo = '/dashboard';

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * The login box (still named "email") takes an email, a username or,
     * for parents, a phone number.
     */
    protected function validateLogin(Request $request)
    {
        $request->validate([
            $this->username() => 'required|string|max:191',
            'password' => 'required|string',
        ], [
            $this->username() . '.required' => 'Enter your email, username or phone number.',
        ]);
    }

    protected function attemptLogin(Request $request)
    {
        $user = $this->findUser(trim((string) $request->input($this->username())));
        $password = (string) $request->input('password');

        if ($user && !empty($user->is_disabled) && Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                $this->username() => 'This account has been disabled. Please contact the school.',
            ]);
        }

        return $this->guard()->attempt($this->credentials($request), $request->boolean('remember'));
    }

    protected function credentials(Request $request)
    {
        $login = trim((string) $request->input($this->username()));
        $user = $this->findUser($login);

        if ($user && empty($user->email)) {
            return ['id' => $user->id, 'password' => (string) $request->input('password')];
        }

        return [
            'email' => $user ? $user->email : $login,
            'password' => (string) $request->input('password'),
        ];
    }

    protected function findUser(string $login): ?User
    {
        if ($login === '') return null;
        if (str_contains($login, '@')) {
            return User::where('email', $login)->first();
        }
        $user = User::where('username', $login)->first();
        if (!$user && class_exists(\App\Services\Parents\ParentAccountService::class) && preg_match('/^\+?[0-9 ()-]{7,}$/', $login)) {
            $user = \App\Services\Parents\ParentAccountService::findByPhone($login);
        }
        return $user;
    }

    protected function authenticated(Request $request, $user)
    {
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'last_login_at')) {
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
        }

        $isParent = method_exists($user, 'hasRole') && $user->hasRole('Parent');
        $parentOnly = $isParent && !$user->can('dashboard') && Route::has('parent.dashboard');

        // Temporary password: choose their own first (parents on the parent page, everyone else on Login Details).
        if (!empty($user->must_change_password)) {
            $onlyParentRole = $isParent && $user->roles()->where('name', '!=', 'Parent')->doesntExist();
            return redirect()->route($onlyParentRole && Route::has('parent.password') ? 'parent.password' : 'account.login-details');
        }

        if ($parentOnly) {
            session()->forget('intended');
            return redirect()->intended(route('parent.dashboard'));
        }

        if ($intendedUrl = session('intended')) {
            session()->forget('intended');

            if ($this->isValidIntendedUrl($intendedUrl, $request)) {
                return redirect($intendedUrl);
            }
        }

        return redirect()->intended($this->redirectPath());
    }

    protected function isValidIntendedUrl($url, $request)
    {
        $parsedUrl = parse_url($url);

        if (!isset($parsedUrl['host'])) {
            return true;
        }

        return $parsedUrl['host'] === $request->getHost();
    }

    public function username()
    {
        return 'email';
    }

    public function logout(Request $request)
    {
        $this->guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
