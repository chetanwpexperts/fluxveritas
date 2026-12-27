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
        return !self::disposable($email) && self::receivesMail($email) && !self::usesDisposableMailServer($email);
    }

    /**
     * Big shared mail providers and forwarders: never treated as disposable even if some
     * temporary inbox domain also points at them.
     */
    public const SHARED_PROVIDERS = [
        'google.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'yahoodns.net', 'yahoo.com', 'aol.com', 'icloud.com', 'me.com', 'apple.com',
        'zoho.com', 'zoho.in', 'zoho.eu', 'zoho.com.au', 'zohomail.com', 'protonmail.ch', 'proton.me', 'cloudflare.net', 'mailgun.org', 'sendgrid.net',
        'amazonaws.com', 'amazonses.com', 'improvmx.com', 'forwardemail.net', 'registrar-servers.com', 'privateemail.com', 'secureserver.net',
        'hostinger.com', 'hostinger.in', 'titan.email', 'ovh.net', 'ionos.com', 'kundenserver.de', 'gmx.net', 'web.de', 'mail.ru', 'yandex.net',
        'yandex.ru', 'messagingengine.com', 'fastmail.com', 'migadu.com', 'mxroute.com', 'rediffmail.com', 'qq.com', '163.com', 'naver.com',
        'hostgator.com', 'bluehost.com', 'siteground.net', 'godaddy.com', 'emailsrvr.com', 'mimecast.com', 'pphosted.com', 'barracudanetworks.com',
        'tutanota.de', 'tuta.io', 'gandi.net', 'namecheap.com', 'larksuite.com', 'mailbox.org', 'posteo.de', 'mail.de',
    ];

    public static function sharedProvider(string $host): bool
    {
        $host = rtrim(strtolower($host), '.');
        foreach (self::SHARED_PROVIDERS as $provider) {
            if ($host === $provider || str_ends_with($host, '.'.$provider)) {
                return true;
            }
        }
        return false;
    }

    /** Mail server host names for a domain (MX, or the domain itself when it has none). */
    public static function mailHosts(string $domain): array
    {
        $records = @dns_get_record($domain.'.', DNS_MX) ?: [];
        $hosts = [];
        foreach ($records as $r) {
            $target = rtrim(strtolower((string) ($r['target'] ?? '')), '.');
            if ($target !== '' && preg_match('/\A[a-z0-9.-]{1,253}\z/', $target)) {
                $hosts[$target] = true;
            }
        }
        return $hosts === [] ? [$domain] : array_keys($hosts);
    }

    /** @return list<string> IPv4 addresses of a host */
    public static function hostIps(string $host): array
    {
        return array_values(array_unique(@gethostbynamel($host.'.') ?: []));
    }

    /**
     * Temporary inbox services move to new domains all the time, but keep the same mail
     * servers. A domain whose mail servers are known to serve temporary inboxes is refused.
     * Production only (DNS check), and only for servers learned by outraq:email:learn-servers.
     */
    public static function usesDisposableMailServer(string $email): bool
    {
        if (!config('portal.email_dns_check')) {
            return false;
        }
        $domain = self::domain($email);
        if ($domain === '' || !preg_match('/\A[a-z0-9.-]{1,253}\z/', $domain)) {
            return false;
        }
        try {
            if (!\Illuminate\Support\Facades\DB::table('disposable_mail_servers')->exists()) {
                return false;
            }
            foreach (self::mailHosts($domain) as $host) {
                if (self::sharedProvider($host)) {
                    continue;
                }
                $values = array_merge([['host', $host]], array_map(fn ($ip) => ['ip', $ip], self::hostIps($host)));
                foreach ($values as [$kind, $value]) {
                    if (\Illuminate\Support\Facades\DB::table('disposable_mail_servers')->where('kind', $kind)->where('value', $value)->exists()) {
                        return true;
                    }
                }
            }
        } catch (\Throwable) {
            return false;
        }
        return false;
    }

    /** @return list<string> */
    public static function listedDomains(): array
    {
        return array_keys(self::list());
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
