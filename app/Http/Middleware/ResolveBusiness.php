<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Tenancy\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;

/** Binds the {business} route segment to the tenant context, only for members (404 otherwise). */
class ResolveBusiness
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(route('login'));
        }
        $business = $user->businesses()->where('businesses.id', $request->route('business'))->first();
        if ($business === null) {
            abort(404);
        }
        $cur = app(CurrentBusiness::class);
        $cur->set(Business::find($business->id), $user, $business->pivot->role);
        $request->route()->setParameter('business', $cur->business());
        view()->share('biz', $cur->business());
        view()->share('role', $cur->role());
        view()->share('cur', $cur);

        return $next($request);
    }

    public function terminate(): void
    {
        app(CurrentBusiness::class)->clear();
    }
}
