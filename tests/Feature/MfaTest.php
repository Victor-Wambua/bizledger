<?php

use App\Models\ApiToken;
use App\Models\User;
use App\Services\MfaService;
use App\Services\Totp;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mfa.enforce' => true]);
});

function enrol(User $u, ?string $secret = null): string
{
    $secret ??= Totp::generateSecret();
    $u->forceFill(['totp_secret' => $secret, 'totp_confirmed_at' => now(), 'totp_last_step' => 0])->save();

    return $secret;
}

it('matches the RFC 6238 test vectors (SHA-1, 8 digits) and RFC 4226 HOTP vectors', function () {
    $secret = Totp::base32Encode('12345678901234567890');
    foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'] as $t => $code) {
        expect(Totp::code($secret, $t, 8))->toBe($code);
    }
    foreach (['755224', '287082', '359152', '969429', '338314'] as $counter => $code) {
        expect(Totp::hotp('12345678901234567890', $counter))->toBe($code);
    }
    // SHA-256 / SHA-512 vectors from RFC 6238 appendix B
    expect(Totp::hotp('12345678901234567890123456789012', intdiv(59, 30), 8, 'sha256'))->toBe('46119246')
        ->and(Totp::hotp('1234567890123456789012345678901234567890123456789012345678901234', intdiv(59, 30), 8, 'sha512'))->toBe('90693936');
});

it('round-trips base32 and builds a standard otpauth URI', function () {
    expect(Totp::base32Encode('foobar'))->toBe('MZXW6YTBOI')->and(Totp::base32Decode('MZXW6YTBOI'))->toBe('foobar');
    $s = Totp::generateSecret();
    expect(strlen(Totp::base32Decode($s)))->toBe(20);
    expect(Totp::uri($s, 'a@b.test', 'BizLedger'))->toStartWith('otpauth://totp/BizLedger%3Aa%40b.test?secret='.$s);
});

it('accepts a code within one step either side but not outside, and rejects replay', function () {
    $s = Totp::generateSecret();
    $now = 1_700_000_000;
    $good = Totp::code($s, $now);
    expect(Totp::verify($s, $good, 0, $now))->toBe(intdiv($now, 30))
        ->and(Totp::verify($s, Totp::code($s, $now - 30), 0, $now))->not->toBeNull()
        ->and(Totp::verify($s, Totp::code($s, $now - 90), 0, $now))->toBeNull()
        ->and(Totp::verify($s, $good, intdiv($now, 30), $now))->toBeNull()   // replay of the same step
        ->and(Totp::verify($s, 'abcdef', 0, $now))->toBeNull()
        ->and(Totp::verify($s, '12345', 0, $now))->toBeNull();
});

it('renders the enrolment QR server-side as inline SVG without external requests', function () {
    $svg = MfaService::qrSvg('otpauth://totp/x?secret=ABC');
    expect($svg)->toStartWith('<svg')->and(str_replace('http://www.w3.org/2000/svg', '', $svg))->not->toContain('http')->not->toContain('href=')->not->toContain('<image');
});

it('forces owners and accountants to enrol before reaching any app page, but not viewers', function () {
    $owner = mkUser();
    $biz = mkBusiness($owner);
    $this->actingAs($owner)->get("/b/{$biz->id}")->assertRedirect(route('mfa.setup'));
    $this->actingAs($owner)->get('/businesses')->assertRedirect(route('mfa.setup'));
    $this->actingAs($owner)->getJson("/b/{$biz->id}/transactions")->assertStatus(403)->assertJson(['error' => 'mfa_setup_required']);
    $this->actingAs($owner)->get(route('mfa.setup'))->assertOk()->assertSee('<svg', false);
    $acct = member($biz, 'accountant');
    $this->actingAs($acct)->get("/b/{$biz->id}/reports/cash-flow")->assertRedirect(route('mfa.setup'));
    foreach (['bookkeeper', 'viewer'] as $role) {
        $this->actingAs(member($biz, $role))->get("/b/{$biz->id}")->assertOk();
    }
});

it('enrols with a valid code, shows single-use recovery codes, and unlocks the app', function () {
    $owner = mkUser();
    $biz = mkBusiness($owner);
    $this->actingAs($owner)->get(route('mfa.setup'));
    $secret = session('mfa_pending_secret');
    $this->post(route('mfa.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
    expect(MfaService::enrolled($owner->fresh()))->toBeFalse();
    $res = $this->post(route('mfa.confirm'), ['code' => Totp::code($secret, time())])->assertOk()->assertSee('recovery-codes', false);
    expect(MfaService::enrolled($owner->fresh()))->toBeTrue()->and(DB::table('recovery_codes')->where('user_id', $owner->id)->count())->toBe(8);
    expect($owner->fresh()->getRawOriginal('totp_secret'))->not->toContain($secret);   // encrypted at rest
    $this->get("/b/{$biz->id}")->assertOk();
});

it('requires a challenge after login for enrolled users and blocks privileged routes until passed', function () {
    $owner = mkUser('mfa@example.test');
    $biz = mkBusiness($owner);
    $secret = enrol($owner);
    $this->post('/login', ['email' => 'mfa@example.test', 'password' => 'password-1234'])->assertRedirect();
    $this->get("/b/{$biz->id}/settings/periods")->assertRedirect(route('mfa.challenge'));
    $this->post("/b/{$biz->id}/settings/periods/lock", ['month' => '2026-10'])->assertRedirect(route('mfa.challenge'));
    $this->get("/b/{$biz->id}/approvals")->assertRedirect(route('mfa.challenge'));
    $this->post(route('mfa.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
    $this->get("/b/{$biz->id}")->assertRedirect(route('mfa.challenge'));
    $this->post(route('mfa.verify'), ['code' => Totp::code($secret, time())])->assertRedirect();
    $this->get("/b/{$biz->id}/settings/periods")->assertOk();
    // the same code cannot be used again (replay) in a new session
    $this->post('/logout');
    $this->post('/login', ['email' => 'mfa@example.test', 'password' => 'password-1234']);
    $this->post(route('mfa.verify'), ['code' => Totp::code($secret, time())])->assertSessionHasErrors('code');
});

it('locks the account after repeated wrong codes, even for a correct code afterwards', function () {
    $u = mkUser('lock@example.test');
    mkBusiness($u);
    $secret = enrol($u);
    $this->actingAs($u);
    app('session')->put('mfa_ok', false);
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('mfa.verify'), ['code' => '00000'.$i]);
    }
    expect($u->fresh()->mfa_locked_until)->not->toBeNull();
    $this->post(route('mfa.verify'), ['code' => Totp::code($secret, time())])->assertSessionHasErrors('code');
    $this->get(route('mfa.challenge'))->assertSee('Too many wrong codes');
    $u->forceFill(['mfa_locked_until' => now()->subMinute()])->save();
    $this->post(route('mfa.verify'), ['code' => Totp::code($secret, time())])->assertRedirect();
});

it('throttles the challenge endpoint', function () {
    $u = mkUser();
    mkBusiness($u);
    enrol($u);
    $codes = [];
    for ($i = 0; $i < 14; $i++) {
        $codes[] = $this->actingAs($u)->post(route('mfa.verify'), ['code' => '12345'.($i % 10)])->status();
    }
    expect(in_array(429, $codes, true))->toBeTrue();
});

it('recovery codes work exactly once, are stored hashed, and regenerating invalidates the old set', function () {
    $u = mkUser('rec@example.test');
    $biz = mkBusiness($u);
    $secret = enrol($u);
    $codes = app(MfaService::class)->newRecoveryCodes($u);
    expect(DB::table('recovery_codes')->where('code_hash', $codes[0])->exists())->toBeFalse();
    $this->post('/login', ['email' => 'rec@example.test', 'password' => 'password-1234']);
    $this->post(route('mfa.verify'), ['code' => $codes[0]])->assertRedirect();
    $this->get("/b/{$biz->id}")->assertOk();
    $this->post('/logout');
    $this->post('/login', ['email' => 'rec@example.test', 'password' => 'password-1234']);
    $this->post(route('mfa.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');   // single use
    $this->post(route('mfa.verify'), ['code' => $codes[1]])->assertRedirect();                   // another code still fine
    // regenerate with a fresh TOTP code (new step so no replay clash)
    $u = $u->fresh();
    $u->forceFill(['totp_last_step' => 0])->save();
    $this->post(route('mfa.recovery'), ['code' => Totp::code($secret, time())])->assertOk();
    $this->post('/logout');
    $this->post('/login', ['email' => 'rec@example.test', 'password' => 'password-1234']);
    $this->post(route('mfa.verify'), ['code' => $codes[2]])->assertSessionHasErrors('code');
});

it('lets non-privileged users opt in and out, but never lets owners or accountants turn it off', function () {
    $owner = mkUser();
    $biz = mkBusiness($owner);
    $viewer = member($biz, 'viewer');
    $secret = enrol($viewer);
    $this->actingAs($viewer)->withSession(['mfa_ok' => true]);
    $this->post(route('mfa.disable'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post(route('mfa.disable'), ['code' => Totp::code($secret, time())])->assertRedirect();
    expect(MfaService::enrolled($viewer->fresh()))->toBeFalse();
    $os = enrol($owner);
    $this->actingAs($owner)->withSession(['mfa_ok' => true])->post(route('mfa.disable'), ['code' => Totp::code($os, time())])->assertSessionHas('error');
    expect(MfaService::enrolled($owner->fresh()))->toBeTrue();
});

it('an owner who has not passed MFA cannot use the API either way: API tokens need a session to be created', function () {
    $owner = mkUser();
    $biz = mkBusiness($owner);
    $this->actingAs($owner)->post("/b/{$biz->id}/settings/tokens", ['name' => 't', 'ability' => 'read'])->assertRedirect(route('mfa.setup'));
    expect(ApiToken::withoutGlobalScopes()->count())->toBe(0);
});
