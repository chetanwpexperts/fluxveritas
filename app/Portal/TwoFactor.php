<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Two-factor login with an authenticator app. The secret is encrypted at rest, each code
 * works once (replay is refused), and recovery codes are stored only as hashes.
 */
final class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public static function enabled(User $user): bool
    {
        // Read from the database, not the in-memory user, so a change made earlier in this request counts.
        return DB::table('users')->where('id', $user->id)->whereNotNull('two_factor_confirmed_at')->whereNotNull('two_factor_secret')->exists();
    }

    /** Starts setup with a new secret; nothing is enforced until confirmed. Returns the secret. */
    public static function begin(User $user): string
    {
        abort_if(self::enabled($user), 409, 'Two-factor login is already on.');
        $secret = Totp::newSecret();
        DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => Crypt::encryptString($secret), 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'updated_at' => now()]);
        return $secret;
    }

    public static function pendingSecret(User $user): ?string
    {
        $row = DB::table('users')->where('id', $user->id)->first(['two_factor_secret', 'two_factor_confirmed_at']);
        return $row && $row->two_factor_secret && $row->two_factor_confirmed_at === null ? Crypt::decryptString($row->two_factor_secret) : null;
    }

    /** Confirms setup with a code from the app. Returns the recovery codes to show once, or null. */
    public static function confirm(User $user, string $code): ?array
    {
        return DB::transaction(function () use ($user, $code) {
            $row = DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['two_factor_secret', 'two_factor_confirmed_at']);
            if (!$row || !$row->two_factor_secret || $row->two_factor_confirmed_at !== null) {
                return null;
            }
            $step = Totp::match(Crypt::decryptString($row->two_factor_secret), $code);
            if ($step === null) {
                return null;
            }
            $codes = self::newCodes();
            DB::table('users')->where('id', $user->id)->update([
                'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step,
                'two_factor_recovery_codes' => self::hashCodes($codes), 'updated_at' => now(),
            ]);
            return $codes;
        });
    }

    /** Checks a login code or a recovery code; each works only once. */
    public static function verify(int $userId, string $input): bool
    {
        return DB::transaction(function () use ($userId, $input) {
            $row = DB::table('users')->where('id', $userId)->lockForUpdate()
                ->first(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_recovery_codes']);
            if (!$row || !$row->two_factor_secret || $row->two_factor_confirmed_at === null) {
                return false;
            }
            $input = trim($input);
            $step = Totp::match(Crypt::decryptString($row->two_factor_secret), $input);
            if ($step !== null) {
                if ($row->two_factor_last_step !== null && $step <= (int) $row->two_factor_last_step) {
                    return false;
                }
                DB::table('users')->where('id', $userId)->update(['two_factor_last_step' => $step]);
                return true;
            }
            $hashes = $row->two_factor_recovery_codes ? json_decode(Crypt::decryptString($row->two_factor_recovery_codes), true) : [];
            $candidate = hash('sha256', strtoupper(str_replace([' ', '-'], '', $input)));
            foreach ($hashes as $i => $hash) {
                if (hash_equals($hash, $candidate)) {
                    unset($hashes[$i]);
                    DB::table('users')->where('id', $userId)->update(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes)))]);
                    return true;
                }
            }
            return false;
        });
    }

    public static function recoveryLeft(User $user): int
    {
        $value = DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes');
        return $value ? count(json_decode(Crypt::decryptString($value), true) ?: []) : 0;
    }

    public static function regenerate(User $user): array
    {
        abort_unless(self::enabled($user), 409);
        $codes = self::newCodes();
        DB::table('users')->where('id', $user->id)->update(['two_factor_recovery_codes' => self::hashCodes($codes), 'updated_at' => now()]);
        return $codes;
    }

    public static function disable(User $user): void
    {
        DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'updated_at' => now()]);
    }

    private static function newCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = strtoupper(Str::random(10));
            $raw = preg_replace('/[^A-Z0-9]/', 'X', $raw);
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
        }
        return $codes;
    }

    private static function hashCodes(array $codes): string
    {
        return Crypt::encryptString(json_encode(array_map(fn ($c) => hash('sha256', str_replace('-', '', $c)), $codes)));
    }
}
