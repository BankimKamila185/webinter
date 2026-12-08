<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SafeHttpClient
{
    public const MAX_REDIRECTS = 3;
    public const TIMEOUT_SECONDS = 8;
    public const MAX_BODY_BYTES = 2 * 1024 * 1024; // 2 MB

    /**
     * Domains known to block automated scraping or require login walls.
     *
     * @var list<string>
     */
    private const BLOCKED_SOCIAL_HOSTS = [
        'instagram.com',
        'www.instagram.com',
        'facebook.com',
        'www.facebook.com',
        'm.facebook.com',
        'fb.com',
        'linkedin.com',
        'www.linkedin.com',
        'x.com',
        'twitter.com',
    ];

    public function isSocialWalledHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }

        foreach (self::BLOCKED_SOCIAL_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate URL scheme and ensure DNS does not resolve to private/internal IP ranges.
     */
    public function assertSafePublicUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new \InvalidArgumentException('Malformed URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Only HTTP and HTTPS URLs are permitted.');
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new \InvalidArgumentException('Internal or localhost URLs are not permitted.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! $this->isPublicIp($host)) {
                throw new \InvalidArgumentException('Private or reserved IP addresses are not permitted.');
            }
            return;
        }

        $ips = @gethostbynamel($host);
        if (! is_array($ips) || $ips === []) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (! is_array($aaaa) || $aaaa === []) {
                throw new \RuntimeException('Could not resolve target hostname.');
            }
            foreach ($aaaa as $record) {
                $ip = $record['ipv6'] ?? '';
                if ($ip === '' || ! $this->isPublicIp($ip)) {
                    throw new \InvalidArgumentException('Hostname resolved to a non-public IPv6 address.');
                }
            }
            return;
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new \InvalidArgumentException('Hostname resolved to a private or reserved IP address.');
            }
        }
    }

    /**
     * Fetch a public URL safely with SSRF checks, redirect limits, timeouts, and size cap.
     *
     * @return array{ok: bool, status: int, final_url: string, body: string, blocked: bool, reason: ?string}
     */
    public function fetch(string $url): array
    {
        if ($this->isSocialWalledHost($url)) {
            return [
                'ok' => false,
                'status' => 403,
                'final_url' => $url,
                'body' => '',
                'blocked' => true,
                'reason' => 'Social platform restricts automated reading. Please confirm or upload details manually.',
            ];
        }

        $currentUrl = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $this->assertSafePublicUrl($currentUrl);

            $response = Http::withOptions([
                'allow_redirects' => false,
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => 5,
            ])->withHeaders([
                'User-Agent' => 'AIBuildsMyWebsiteBot/1.0 (+https://websites.co.in; respectful-public-fetch)',
                'Accept' => 'text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8',
            ])->get($currentUrl);

            $status = $response->status();

            if ($status >= 300 && $status < 400) {
                $location = $response->header('Location');
                if (! is_string($location) || trim($location) === '') {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'final_url' => $currentUrl,
                        'body' => '',
                        'blocked' => false,
                        'reason' => 'Redirect response missing Location header.',
                    ];
                }
                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
                if ($this->isSocialWalledHost($currentUrl)) {
                    return [
                        'ok' => false,
                        'status' => 403,
                        'final_url' => $currentUrl,
                        'body' => '',
                        'blocked' => true,
                        'reason' => 'Redirected to a social platform that restricts automated reading.',
                    ];
                }
                continue;
            }

            if (in_array($status, [401, 403, 429], true)) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'final_url' => $currentUrl,
                    'body' => '',
                    'blocked' => true,
                    'reason' => "Remote site returned HTTP {$status} (access restricted or rate limited).",
                ];
            }

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'final_url' => $currentUrl,
                    'body' => '',
                    'blocked' => false,
                    'reason' => "Remote site returned HTTP {$status}.",
                ];
            }

            $body = Str::limit((string) $response->body(), self::MAX_BODY_BYTES, '');

            if ($this->looksLikeBotGate($body)) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'final_url' => $currentUrl,
                    'body' => '',
                    'blocked' => true,
                    'reason' => 'Remote page is protected by an anti-bot or login gate. Please supply details manually.',
                ];
            }

            return [
                'ok' => true,
                'status' => $status,
                'final_url' => $currentUrl,
                'body' => $body,
                'blocked' => false,
                'reason' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 310,
            'final_url' => $currentUrl,
            'body' => '',
            'blocked' => false,
            'reason' => 'Too many redirects.',
        ];
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('/^https?:\/\//i', $location)) {
            return $location;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            throw new \InvalidArgumentException('Invalid base URL for redirect.');
        }

        $port = isset($base['port']) ? ':' . $base['port'] : '';
        if (str_starts_with($location, '//')) {
            return $base['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $base['scheme'] . '://' . $base['host'] . $port . $location;
        }

        $path = $base['path'] ?? '/';
        $dir = rtrim(dirname($path), '/');

        return $base['scheme'] . '://' . $base['host'] . $port . $dir . '/' . $location;
    }

    private function looksLikeBotGate(string $html): bool
    {
        $sample = strtolower(substr($html, 0, 8000));

        return str_contains($sample, 'cf-turnstile')
            || str_contains($sample, 'just a moment...')
            || str_contains($sample, 'enable javascript and cookies to continue')
            || (str_contains($sample, 'captcha') && strlen($html) < 12000);
    }
}
