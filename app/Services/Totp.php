<?php

namespace App\Services;

/** RFC 6238 TOTP (HMAC-SHA1 by default) and RFC 4648 base32, no external dependency. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[\s=-]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) {
            $p = strpos(self::ALPHABET, $c);
            if ($p === false) {
                return '';
            }
            $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }

    public static function code(string $secretBase32, int $timestamp, int $digits = 6, string $algo = 'sha1', int $period = 30): string
    {
        return self::hotp(self::base32Decode($secretBase32), intdiv($timestamp, $period), $digits, $algo);
    }

    public static function hotp(string $key, int $counter, int $digits = 6, string $algo = 'sha1'): string
    {
        $hash = hash_hmac($algo, pack('J', $counter), $key, true);
        $o = ord($hash[strlen($hash) - 1]) & 0x0F;
        $bin = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);

        return str_pad((string) ($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verify within +-$window steps. Returns the matched time step (to store for replay protection) or null.
     * A step <= $lastStep is rejected so a code can never be used twice.
     */
    public static function verify(string $secretBase32, string $code, int $lastStep = 0, ?int $now = null, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $step = intdiv($now ?? time(), 30);
        for ($i = -$window; $i <= $window; $i++) {
            $s = $step + $i;
            if ($s > $lastStep && hash_equals(self::hotp(self::base32Decode($secretBase32), $s), $code)) {
                return $s;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }
}
