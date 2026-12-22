<?php

namespace AbuseIO\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Class Authenticate.
 */
class Authenticate
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure                 $next
     *
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (!Auth::check()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response('Unauthorized.', 401);
            } else {
                return redirect()->route('login');
            }
        }

        // end sessions of users or accounts that were disabled after login
        $user = Auth::user();
        $messages = [];
        if ($user->id !== 1 && ($user->disabled || !$user->mayLogin($messages))) {
            Auth::logout();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
