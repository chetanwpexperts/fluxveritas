<?php
namespace App\Portal;

/**
 * Keeps out throwaway sign-ups: temporary inbox services (an open list of over 12,000
 * domains) and, in production, domains that cannot receive email at all.
 */
final class EmailPolicy
{
    public const MESSAGE = 'Use a permanent email address. Temporary or disposable email services are not accepted.';

    /** @var array<string,true>|null */
    private static ?array $disposable = null;

    public static function domain(string $email): string
    {
        $at = strrpos($email, '@');
        return $at === false ? '' : rtrim(strtolower(trim(substr($email, $at + 1))), '.');
    }

    public static function disposable(string $email): bool
    {
        $domain = self::domain($email);
        if ($domain === '') {
            return true;
        }
        $list = self::list();
        // Also catches subdomains such as anything.mailinator.com.
        $parts = explode('.', $domain);
        for ($i = 0; $i < count($parts) - 1; $i++) {
            if (isset($list[implode('.', array_slice($parts, $i))])) {
                return true;
            }
        }
        return false;
    }

    /** True when the domain publishes a mail server (MX) or an address mail can fall back to. */
    public static function receivesMail(string $email): bool
    {
        if (!config('portal.email_dns_check')) {
            return true;
        }
        $domain = self::domain($email);
        if ($domain === '' || !preg_match('/\A[a-z0-9.-]{1,253}\z/', $domain)) {
            return false;
        }
        return checkdnsrr($domain.'.', 'MX') || checkdnsrr($domain.'.', 'A') || checkdnsrr($domain.'.', 'AAAA');
    }

    public static function allowed(string $email): bool
    {
        return !self::disposable($email) && self::receivesMail($email);
    }

    /** Laravel validation rule. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && !self::allowed($value)) {
                $fail(self::MESSAGE);
            }
        };
    }

    /**
     * One mailbox, however it is written: drops +tags, and for Gmail also dots and the
     * googlemail.com alias. Used so one person cannot claim the launch offer many times.
     */
    public static function mailboxKey(string $email): string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        $local = $at === false ? $email : substr($email, 0, $at);
        $domain = self::domain($email);
        $local = explode('+', $local, 2)[0];
        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }
        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }
        return hash_hmac('sha256', $local.'@'.$domain, (string) config('app.key'));
    }

    /** @return array<string,true> */
    private static function list(): array
    {
        if (self::$disposable === null) {
            self::$disposable = [];
            foreach (file(resource_path('data/disposable-email-domains.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if ($line !== '' && $line[0] !== '#') {
                    self::$disposable[strtolower(trim($line))] = true;
                }
            }
        }
        return self::$disposable;
    }
}
