<?php

namespace App\Services\Mail;

/**
 * Reads a raw email (RFC 5322 / MIME) into headers, the HTML and plain-text bodies and attachments.
 * Handles nested multipart parts, base64 and quoted-printable, encoded-word headers and other charsets.
 */
class MimeParser
{
    /**
     * @return array{headers: array<string, string>, html: ?string, text: ?string, attachments: list<array{filename: string, content_type: string, content_id: ?string, inline: bool, content: string}>}
     */
    public function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $result = ['headers' => [], 'html' => null, 'text' => null, 'attachments' => []];
        [$headers, $body] = $this->split($raw);
        $result['headers'] = $headers;
        $this->walk($headers, $body, $result);

        return $result;
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function split(string $part): array
    {
        $pos = strpos($part, "\n\n");
        $head = $pos === false ? $part : substr($part, 0, $pos);
        $body = $pos === false ? '' : substr($part, $pos + 2);

        // Unfold continuation lines, then read "Name: value".
        $head = preg_replace("/\n[ \t]+/", ' ', $head) ?? $head;
        $headers = [];
        foreach (explode("\n", $head) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $name = $this->headerName(trim($name));
            $value = $this->decodeHeader(trim($value));
            // Keep repeated headers (Received, etc.) joined, the first one first.
            $headers[$name] = isset($headers[$name]) ? $headers[$name]."\n".$value : $value;
        }

        return [$headers, $body];
    }

    /** @param array<string, string> $headers */
    private function walk(array $headers, string $body, array &$result, int $depth = 0): void
    {
        $type = $this->param($headers['Content-Type'] ?? 'text/plain', null);
        $type = strtolower($type ?: 'text/plain');

        if (str_starts_with($type, 'multipart/') && $depth < 10) {
            $boundary = $this->param($headers['Content-Type'] ?? '', 'boundary');
            if ($boundary === null || $boundary === '') {
                return;
            }
            $chunks = explode('--'.$boundary, $body);
            array_shift($chunks); // preamble
            foreach ($chunks as $chunk) {
                if (str_starts_with($chunk, '--')) {
                    break; // closing boundary
                }
                [$h, $b] = $this->split(ltrim($chunk, "\n"));
                $this->walk($h, $b, $result, $depth + 1);
            }

            return;
        }

        if ($type === 'message/rfc822' && $depth < 10) {
            // A forwarded email: show it as an attachment.
            $result['attachments'][] = [
                'filename' => 'forwarded.eml', 'content_type' => $type, 'content_id' => null, 'inline' => false,
                'content' => $this->decodeBody($body, $headers),
            ];

            return;
        }

        $disposition = strtolower($this->param($headers['Content-Disposition'] ?? '', null) ?? '');
        $filename = $this->param($headers['Content-Disposition'] ?? '', 'filename')
            ?? $this->param($headers['Content-Type'] ?? '', 'name');
        $contentId = isset($headers['Content-Id']) ? trim($headers['Content-Id'], '<> ') : null;
        $content = $this->decodeBody($body, $headers);

        $isBody = $disposition !== 'attachment' && $filename === null && in_array($type, ['text/html', 'text/plain'], true);
        if ($isBody) {
            $content = $this->toUtf8($content, $this->param($headers['Content-Type'] ?? '', 'charset'));
            if ($type === 'text/html' && $result['html'] === null) {
                $result['html'] = $content;

                return;
            }
            if ($type === 'text/plain' && $result['text'] === null) {
                $result['text'] = $content;

                return;
            }
        }

        $result['attachments'][] = [
            'filename' => $filename ?: ($contentId ?: 'attachment').$this->extension($type),
            'content_type' => $type,
            'content_id' => $contentId,
            'inline' => $disposition === 'inline' || ($contentId !== null && $disposition !== 'attachment'),
            'content' => $content,
        ];
    }

    /** @param array<string, string> $headers */
    private function decodeBody(string $body, array $headers): string
    {
        return match (strtolower(trim($headers['Content-Transfer-Encoding'] ?? '7bit'))) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body) ?? '', false),
            'quoted-printable' => rtrim(str_replace("\r\n", "\n", quoted_printable_decode(str_replace("\n", "\r\n", $body))), "\n"),
            default => rtrim($body, "\n"),
        };
    }

    /**
     * Read a header value or one of its parameters: `text/html; charset="utf-8"`.
     * With $name null, returns the value before the first ";".
     */
    public function param(string $header, ?string $name): ?string
    {
        $parts = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $header) ?: [];
        if ($name === null) {
            return trim($parts[0] ?? '');
        }
        $found = [];
        foreach (array_slice($parts, 1) as $p) {
            if (! str_contains($p, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $p, 2);
            $found[strtolower(trim($k))] = trim(trim($v), '"');
        }
        if (isset($found[$name])) {
            return $found[$name];
        }
        // RFC 2231: filename*=utf-8''na%C3%AFve.pdf
        if (isset($found[$name.'*'])) {
            $v = $found[$name.'*'];
            $bits = explode("'", $v, 3);

            return rawurldecode(count($bits) === 3 ? $bits[2] : $v);
        }

        return null;
    }

    private function decodeHeader(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return $value;
        }
        // Adjacent encoded words are joined without the space between them (RFC 2047).
        $value = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $value) ?? $value;

        return mb_decode_mimeheader($value);
    }

    private function toUtf8(string $content, ?string $charset): string
    {
        $charset = strtoupper($charset ?: 'UTF-8');
        if ($charset !== 'UTF-8' && $charset !== 'US-ASCII') {
            $converted = @mb_convert_encoding($content, 'UTF-8', $charset);
            if (is_string($converted)) {
                return $converted;
            }
        }

        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
    }

    private function headerName(string $name): string
    {
        return implode('-', array_map(fn ($w) => ucfirst(strtolower($w)), explode('-', $name)));
    }

    private function extension(string $type): string
    {
        return match ($type) {
            'image/png' => '.png', 'image/jpeg' => '.jpg', 'image/gif' => '.gif', 'image/webp' => '.webp',
            'application/pdf' => '.pdf', 'text/calendar' => '.ics', default => '',
        };
    }

    /**
     * Split an address list: `"Doe, Jane" <jane@x.com>, bob@y.com`.
     *
     * @return list<array{email: string, name: ?string}>
     */
    public static function addresses(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        $out = [];
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value) ?: [] as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^>]+)>\s*$/', $item, $m)) {
                $name = trim(trim($m[1]), '"');
                $out[] = ['email' => strtolower(trim($m[2])), 'name' => $name !== '' ? $name : null];
            } else {
                $out[] = ['email' => strtolower($item), 'name' => null];
            }
        }

        return $out;
    }
}
