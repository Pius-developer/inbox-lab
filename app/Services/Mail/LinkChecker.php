<?php

namespace App\Services\Mail;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Opens every link and image in an email and reports what it found.
 *
 * Emails come from strangers, so the server must never be tricked into calling itself or a private
 * network: hosts are resolved first, private and reserved addresses are refused, the request is pinned
 * to the address we checked (no DNS tricks in between) and redirects are reported, not followed.
 */
class LinkChecker
{
    public const MAX_URLS = 40;

    public const BIG_IMAGE = 1_000_000;

    /** @var \Closure(string): list<string> */
    private \Closure $resolver;

    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver ? \Closure::fromCallable($resolver) : fn (string $host) => gethostbynamel($host) ?: [];
    }

    /**
     * @param  list<array{href: string, text: string}>  $links
     * @param  list<array{src: string, alt: ?string, width: ?string}>  $images
     * @param  array<string, int>  $cidSizes  content-id => bytes, for images sent as attachments
     * @return array{links: list<array<string, mixed>>, images: list<array<string, mixed>>}
     */
    public function check(array $links, array $images, array $cidSizes = []): array
    {
        $urls = [];
        foreach ($links as $l) {
            $urls[$l['href']] = true;
        }
        foreach ($images as $i) {
            $urls[$i['src']] = true;
        }
        $results = $this->fetchAll(array_slice(array_keys($urls), 0, self::MAX_URLS));

        $outLinks = [];
        foreach ($links as $l) {
            $outLinks[] = ['url' => $l['href'], 'text' => $l['text']] + ($results[$l['href']] ?? $this->skip($l['href'], 'Not checked: over the '.self::MAX_URLS.'-link limit'));
        }
        $outImages = [];
        foreach ($images as $i) {
            $r = $results[$i['src']] ?? $this->skip($i['src'], 'Not checked');
            if (str_starts_with($i['src'], 'cid:')) {
                $cid = substr($i['src'], 4);
                $r = isset($cidSizes[$cid])
                    ? ['status' => 'ok', 'code' => null, 'note' => 'Attached to the email', 'bytes' => $cidSizes[$cid]]
                    : ['status' => 'broken', 'code' => null, 'note' => 'Points to an attachment that isn\'t in the email', 'bytes' => null];
            } elseif (str_starts_with($i['src'], 'data:')) {
                $r = ['status' => 'warn', 'code' => null, 'note' => 'Embedded as data: URI. Gmail and Outlook don\'t show these', 'bytes' => (int) (strlen($i['src']) * 0.75)];
            }
            $issues = [];
            if ($i['alt'] === null) {
                $issues[] = 'No alt text';
            }
            if (($r['bytes'] ?? 0) > self::BIG_IMAGE) {
                $issues[] = 'Large file ('.round($r['bytes'] / 1_000_000, 1).' MB): slow on phones';
            }
            if (str_starts_with($i['src'], 'http://')) {
                $issues[] = 'Loaded over http://, so some apps block it';
            }
            if (! $i['width']) {
                $issues[] = 'No width attribute: Outlook may show it at full size';
            }
            $outImages[] = ['src' => $i['src'], 'alt' => $i['alt'], 'issues' => $issues] + $r;
        }

        return ['links' => $outLinks, 'images' => $outImages];
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, array{status: string, code: ?int, note: string, bytes: ?int}>
     */
    private function fetchAll(array $urls): array
    {
        $out = [];
        $todo = [];
        foreach ($urls as $url) {
            $why = $this->refuse($url);
            if ($why !== null) {
                $out[$url] = $this->skip($url, $why);

                continue;
            }
            $todo[$url] = $this->pinned($url);
        }
        if (! $todo) {
            return $out;
        }

        $keys = array_keys($todo);
        $responses = Http::pool(function (Pool $pool) use ($todo) {
            foreach ($todo as $url => [$ip, $port, $host]) {
                $pool->as($url)
                    ->withHeaders(['User-Agent' => 'InboxLab-LinkCheck/1.0 (+email testing)'])
                    ->withOptions([
                        'allow_redirects' => false,
                        'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                    ])
                    ->connectTimeout(4)->timeout(6)
                    ->get($url);
            }
        }, concurrency: 8);

        foreach ($keys as $url) {
            $res = $responses[$url] ?? null;
            $out[$url] = $res instanceof Response ? $this->describe($res) : [
                'status' => 'error', 'code' => null, 'bytes' => null,
                'note' => $res instanceof Throwable ? $this->shortError($res) : 'No response',
            ];
        }

        return $out;
    }

    /** @return array{status: string, code: ?int, note: string, bytes: ?int} */
    private function describe(Response $res): array
    {
        $code = $res->status();
        $len = $res->header('Content-Length');
        $bytes = $len !== '' ? (int) $len : strlen($res->body());
        if ($code >= 200 && $code < 300) {
            return ['status' => 'ok', 'code' => $code, 'note' => 'Works', 'bytes' => $bytes];
        }
        if ($code >= 300 && $code < 400) {
            $to = $res->header('Location');

            return ['status' => 'warn', 'code' => $code, 'note' => 'Redirects'.($to ? " to {$to}" : ''), 'bytes' => null];
        }

        return ['status' => 'broken', 'code' => $code, 'note' => $code === 404 ? 'Page not found' : "The server answered {$code}", 'bytes' => null];
    }

    /** Why a URL won't be fetched, or null if it is safe to fetch. */
    private function refuse(string $url): ?string
    {
        if ($url === '' || str_starts_with($url, '#')) {
            return 'Jumps within the email';
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (in_array($scheme, ['mailto', 'tel', 'sms'], true)) {
            return ucfirst($scheme).' link';
        }
        if (in_array($scheme, ['cid', 'data'], true)) {
            return 'Embedded';
        }
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $scheme === '' ? 'Not a full web address' : "Unsupported link type ({$scheme}:)";
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '' || in_array(strtolower($host), ['localhost'], true) || str_ends_with(strtolower($host), '.local') || str_ends_with(strtolower($host), '.test')) {
            return 'Points to a local address. Readers can\'t open it';
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolver)($host);
        if (! $ips) {
            return 'The website\'s name doesn\'t exist (DNS)';
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Points to a private network address. Readers can\'t open it';
            }
        }

        return null;
    }

    /** @return array{0: string, 1: int, 2: string} */
    private function pinned(string $url): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with(strtolower($url), 'https') ? 443 : 80));
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (($this->resolver)($host)[0] ?? '');

        return [$ip, $port, $host];
    }

    /** @return array{status: string, code: null, note: string, bytes: null} */
    private function skip(string $url, string $why): array
    {
        $bad = str_contains($why, 'local') || str_contains($why, 'private') || str_contains($why, 'DNS') || str_contains($why, 'Not a full');

        return ['status' => $bad ? 'broken' : 'skipped', 'code' => null, 'note' => $why, 'bytes' => null];
    }

    private function shortError(Throwable $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            str_contains($m, 'timed out') => 'Took too long to answer',
            str_contains($m, 'SSL') || str_contains($m, 'certificate') => 'Its security certificate is broken',
            str_contains($m, 'resolve') => 'The website\'s name doesn\'t exist (DNS)',
            str_contains($m, 'refused') => 'The server refused the connection',
            default => 'Couldn\'t connect',
        };
    }
}
