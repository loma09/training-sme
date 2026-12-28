<?php

namespace App\Services;

class TwoFactorRecoveryCodes
{
    public const COUNT = 8;

    public const LOW_THRESHOLD = 2;

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Single-use codes shown to the user once, e.g. "k7m2p-x9w4q".
     *
     * @return list<string>
     */
    public static function generate(): array
    {
        $codes = [];
        while (count($codes) < self::COUNT) {
            $raw = '';
            for ($i = 0; $i < 10; $i++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        return array_values(array_unique($codes));
    }

    /**
     * Accepts upper/lower case, spaces, and a missing hyphen. Returns null when the
     * input does not look like a recovery code (for example a 6 digit authenticator code).
     */
    public static function normalize(mixed $input): ?string
    {
        if (! is_string($input)) {
            return null;
        }

        $compact = strtolower(preg_replace('/[\s-]+/', '', $input) ?? '');
        if (! preg_match('/^['.self::ALPHABET.']{10}$/D', $compact)) {
            return null;
        }

        return substr($compact, 0, 5).'-'.substr($compact, 5);
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function hashAll(array $codes): array
    {
        return array_map(self::hash(...), $codes);
    }

    /**
     * Removes the matching hash. Returns the remaining hashes, or null when nothing matched.
     *
     * @param  list<string>  $hashes
     * @return list<string>|null
     */
    public static function consume(array $hashes, string $normalizedCode): ?array
    {
        $candidate = self::hash($normalizedCode);
        $remaining = [];
        $matched = false;
        foreach ($hashes as $hash) {
            if (! $matched && hash_equals($hash, $candidate)) {
                $matched = true;

                continue;
            }
            $remaining[] = $hash;
        }

        return $matched ? $remaining : null;
    }
}
