<?php

namespace App\Http\Controllers;

use App\Services\MfaService;
use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MfaController extends Controller
{
    public function challenge(Request $r)
    {
        if (! MfaService::enrolled($r->user()) || $r->session()->get('mfa_ok')) {
            return redirect()->route('businesses.index');
        }

        return view('mfa.challenge', ['locked' => app(MfaService::class)->isLocked($r->user())]);
    }

    public function verify(Request $r, MfaService $mfa)
    {
        $u = $r->user();
        $d = $r->validate(['code' => 'required|string|max:32']);
        if ($mfa->isLocked($u)) {
            return back()->withErrors(['code' => 'Too many wrong codes. Try again in '.max(1, (int) now()->diffInMinutes($u->mfa_locked_until, false)).' minutes.']);
        }
        if (! $mfa->attempt($u->refresh(), $d['code'])) {
            return back()->withErrors(['code' => 'That code is not valid.']);
        }
        $r->session()->regenerate();
        $r->session()->put('mfa_ok', true);

        return redirect()->intended(route('businesses.index'));
    }

    public function setup(Request $r)
    {
        $u = $r->user();
        if (MfaService::enrolled($u)) {
            return redirect()->route('businesses.index');
        }
        $secret = $r->session()->get('mfa_pending_secret');
        if (! $secret) {
            $secret = Totp::generateSecret();
            $r->session()->put('mfa_pending_secret', $secret);
        }
        $uri = Totp::uri($secret, $u->email, config('mfa.issuer'));

        return view('mfa.setup', ['secret' => $secret, 'qr' => MfaService::qrSvg($uri), 'required' => MfaService::required($u)]);
    }

    public function confirm(Request $r, MfaService $mfa)
    {
        $u = $r->user();
        $secret = $r->session()->get('mfa_pending_secret');
        $d = $r->validate(['code' => 'required|string|max:12']);
        $step = $secret ? Totp::verify($secret, $d['code']) : null;
        if ($step === null) {
            return back()->withErrors(['code' => 'That code did not match. Check your phone clock and try again.']);
        }
        $u->forceFill(['totp_secret' => $secret, 'totp_confirmed_at' => now(), 'totp_last_step' => $step, 'mfa_failures' => 0])->save();
        $r->session()->forget('mfa_pending_secret');
        $r->session()->put('mfa_ok', true);
        $codes = $mfa->newRecoveryCodes($u);

        return view('mfa.codes', ['codes' => $codes, 'first' => true]);
    }

    public function regenerate(Request $r, MfaService $mfa)
    {
        $u = $r->user();
        $d = $r->validate(['code' => 'required|string|max:12']);
        $step = $u->totp_secret ? Totp::verify($u->totp_secret, $d['code'], (int) $u->totp_last_step) : null;
        if ($step === null || $mfa->isLocked($u)) {
            return back()->withErrors(['code' => 'That code is not valid.']);
        }
        $u->forceFill(['totp_last_step' => $step])->save();

        return view('mfa.codes', ['codes' => $mfa->newRecoveryCodes($u), 'first' => false]);
    }

    public function disable(Request $r)
    {
        $u = $r->user();
        if (MfaService::isPrivileged($u)) {
            return back()->with('error', 'Owners and accountants cannot turn two-step sign-in off.');
        }
        $d = $r->validate(['code' => 'required|string|max:12']);
        $step = $u->totp_secret ? Totp::verify($u->totp_secret, $d['code'], (int) $u->totp_last_step) : null;
        if ($step === null) {
            return back()->withErrors(['code' => 'That code is not valid.']);
        }
        $u->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => 0])->save();
        DB::table('recovery_codes')->where('user_id', $u->id)->delete();
        $r->session()->forget('mfa_ok');

        return redirect()->route('mfa.status')->with('ok', 'Two-step sign-in is off.');
    }

    public function status(Request $r, MfaService $mfa)
    {
        $u = $r->user();

        return view('mfa.status', ['enrolled' => MfaService::enrolled($u), 'privileged' => MfaService::isPrivileged($u), 'remaining' => $mfa->remainingRecoveryCodes($u)]);
    }
}
