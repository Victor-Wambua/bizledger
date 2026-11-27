<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Business;
use App\Models\User;
use App\Tenancy\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next)
    {
        $plain = $request->bearerToken();
        $tok = $plain ? ApiToken::withoutGlobalScopes()->where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first() : null;
        if (! $tok) {
            return response()->json(['error' => 'unauthenticated', 'message' => 'Missing or invalid bearer token.'], 401);
        }
        $user = User::find($tok->user_id);
        $business = $user?->businesses()->where('businesses.id', $tok->business_id)->first();
        if (! $business) {
            return response()->json(['error' => 'unauthenticated', 'message' => 'Token no longer valid for this business.'], 401);
        }
        app(CurrentBusiness::class)->set(Business::find($business->id), $user, $business->pivot->role, $tok->ability === 'read');
        $tok->forceFill(['last_used_at' => now()])->save();

        return $next($request);
    }

    public function terminate(): void
    {
        app(CurrentBusiness::class)->clear();
    }
}
