<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Users holding a temporary password (e.g. new parent accounts) must set their
 * own password before using the portal.
 */
class ForcePasswordChange
{
    protected array $allowed = ['parent.password', 'parent.password.update', 'account.login-details', 'account.login-details.update', 'logout'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && !empty($user->must_change_password) && !$request->routeIs(...$this->allowed)) {
            // Parents use the parent portal page; staff and everyone else use Login Details.
            $onlyParent = method_exists($user, 'hasRole') && $user->hasRole('Parent')
                && $user->roles()->where('name', '!=', 'Parent')->doesntExist();
            $target = $onlyParent ? 'parent.password' : 'account.login-details';
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please change your temporary password first.', 'redirect' => route($target)], 403);
            }
            return redirect()->route($target)->with('warning', 'Please choose your own password to continue.');
        }

        return $next($request);
    }
}
