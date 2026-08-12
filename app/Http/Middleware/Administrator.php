<?php

namespace App\Http\Middleware;

use Auth;
use Closure;

class Administrator
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $auth = Auth::user();
        if ($auth && $auth->role && strcasecmp($auth->role->name, 'Administrator') === 0) {
            return $next($request);
        } else {
            return redirect()->route('errors.admin');
        }
    }
}
