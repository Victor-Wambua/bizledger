<?php

namespace App\Http\Middleware;

use App\Services\MfaService;
use Closure;
use Illuminate\Http\Request;

/**
 * Gate for every authenticated app route (the MFA screens and logout are outside it):
 *  - enrolled users must have passed a challenge in this session;
 *  - owners/accountants must be enrolled, and are sent to setup until they are.
 */
class RequireMfa
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u === null || ! config('mfa.enforce')) {
            return $next($request);
        }
        if (MfaService::enrolled($u)) {
            if (! $request->session()->get('mfa_ok')) {
                return $request->expectsJson() ? response()->json(['error' => 'mfa_required'], 403) : redirect()->route('mfa.challenge');
            }

            return $next($request);
        }
        if (MfaService::required($u)) {
            return $request->expectsJson() ? response()->json(['error' => 'mfa_setup_required'], 403) : redirect()->route('mfa.setup')->with('error', 'Owners and accountants must set up two-step sign-in before continuing.');
        }

        return $next($request);
    }
}
