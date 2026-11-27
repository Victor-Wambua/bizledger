<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MfaService
{
    public static function qrSvg(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($text);

        return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
    }

    /** Owner/accountant in any business (these roles can approve, lock and reopen periods). */
    public static function isPrivileged(User $u): bool
    {
        return $u->businesses()->wherePivotIn('role', config('mfa.privileged_roles'))->exists();
    }

    public static function required(User $u): bool
    {
        return config('mfa.enforce') && self::isPrivileged($u);
    }

    public static function enrolled(User $u): bool
    {
        return $u->totp_secret !== null && $u->totp_confirmed_at !== null;
    }

    public function isLocked(User $u): bool
    {
        return $u->mfa_locked_until !== null && $u->mfa_locked_until->isFuture();
    }

    /** Check a TOTP code or a recovery code. Enforces lockout; records replay step; recovery codes are single use. */
    public function attempt(User $u, string $input): bool
    {
        if ($this->isLocked($u)) {
            return false;
        }
        $ok = false;
        $input = trim($input);
        if (preg_match('/^\d{3}\s?\d{3}$/', $input) && $u->totp_secret) {
            $step = Totp::verify($u->totp_secret, $input, (int) $u->totp_last_step);
            if ($step !== null) {
                $u->forceFill(['totp_last_step' => $step])->save();
                $ok = true;
            }
        } elseif ($input !== '') {
            $hash = hash('sha256', strtolower(str_replace([' ', '-'], '', $input)));
            $ok = DB::table('recovery_codes')->where('user_id', $u->id)->where('code_hash', $hash)->whereNull('used_at')->update(['used_at' => now()]) === 1;
        }
        if ($ok) {
            $u->forceFill(['mfa_failures' => 0, 'mfa_locked_until' => null])->save();

            return true;
        }
        $fail = $u->mfa_failures + 1;
        $u->forceFill($fail >= config('mfa.max_failures')
            ? ['mfa_failures' => 0, 'mfa_locked_until' => now()->addMinutes(config('mfa.lock_minutes'))]
            : ['mfa_failures' => $fail])->save();

        return false;
    }

    /** @return array<int,string> plaintext recovery codes (shown once) */
    public function newRecoveryCodes(User $u, int $n = 8): array
    {
        DB::table('recovery_codes')->where('user_id', $u->id)->delete();
        $codes = [];
        for ($i = 0; $i < $n; $i++) {
            $raw = strtolower(Str::random(10));
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
            DB::table('recovery_codes')->insert(['user_id' => $u->id, 'code_hash' => hash('sha256', $raw), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $codes;
    }

    public function remainingRecoveryCodes(User $u): int
    {
        return DB::table('recovery_codes')->where('user_id', $u->id)->whereNull('used_at')->count();
    }
}
