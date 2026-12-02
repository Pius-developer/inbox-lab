<?php

namespace App\Services\Mail;

use App\Models\Inbox;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Turns what an app sent into a stored Message, whether it came as JSON fields or as a raw MIME email.
 * Checks (spam, links, images, email-app support) run after the response is sent.
 */
class Capture
{
    public function __construct(private MimeParser $parser, private Checker $checker) {}

    /**
     * Fields as sent to POST /api/v1/send. We build a real MIME email from them, so the Source tab
     * shows exactly what a mail server would receive.
     *
     * @param  array<string, mixed>  $in
     */
    public function fromFields(Inbox $inbox, array $in): Message
    {
        $email = (new Email)
            ->from($this->address($in['from']))
            ->subject((string) ($in['subject'] ?? ''));
        foreach (['to', 'cc', 'bcc'] as $field) {
            foreach ((array) ($in[$field] ?? []) as $a) {
                $email->{'add'.ucfirst($field)}($this->address($a));
            }
        }
        if (! empty($in['reply_to'])) {
            $email->replyTo($this->address($in['reply_to']));
        }
        if (isset($in['html'])) {
            $email->html((string) $in['html']);
        }
        if (isset($in['text'])) {
            $email->text((string) $in['text']);
        }
        foreach ((array) ($in['headers'] ?? []) as $name => $value) {
            $email->getHeaders()->addTextHeader((string) $name, (string) $value);
        }
        foreach ((array) ($in['attachments'] ?? []) as $a) {
            $bytes = base64_decode((string) $a['content'], true) ?: '';
            if (! empty($a['content_id'])) {
                $email->embed($bytes, (string) $a['content_id'], $a['content_type'] ?? null);
            } else {
                $email->attach($bytes, (string) $a['filename'], $a['content_type'] ?? null);
            }
        }
        // Bcc is dropped from the headers by mail servers but we want to show it.
        $raw = $email->toString();

        return $this->store($inbox, $raw, 'api', bccOverride: array_map(fn ($a) => $this->toArray($this->address($a)), (array) ($in['bcc'] ?? [])));
    }

    /** A raw email, exactly as a mail server would get it (POST /api/v1/send/raw). */
    public function fromRaw(Inbox $inbox, string $raw, string $source = 'raw'): Message
    {
        return $this->store($inbox, $raw, $source);
    }

    /** @param list<array{email: string, name: ?string}>|null $bccOverride */
    private function store(Inbox $inbox, string $raw, string $source, ?array $bccOverride = null): Message
    {
        $p = $this->parser->parse($raw);
        $h = $p['headers'];
        $from = MimeParser::addresses($h['From'] ?? null)[0] ?? ['email' => null, 'name' => null];

        $message = DB::transaction(function () use ($inbox, $raw, $source, $p, $h, $from, $bccOverride) {
            $message = $inbox->messages()->create([
                'source' => $source,
                'message_id' => isset($h['Message-Id']) ? trim($h['Message-Id'], '<> ') : null,
                'from_email' => $from['email'],
                'from_name' => $from['name'],
                'to' => MimeParser::addresses($h['To'] ?? null),
                'cc' => MimeParser::addresses($h['Cc'] ?? null) ?: null,
                'bcc' => $bccOverride ?: (MimeParser::addresses($h['Bcc'] ?? null) ?: null),
                'reply_to' => $h['Reply-To'] ?? null,
                'subject' => Str::limit($h['Subject'] ?? '', 250, ''),
                'html' => $p['html'],
                'text' => $p['text'],
                'headers' => $h,
                'raw' => $raw,
                'size' => strlen($raw),
            ]);

            foreach ($p['attachments'] as $i => $a) {
                $path = "attachments/{$message->id}/{$i}";
                Storage::disk('local')->put($path, $a['content']);
                $message->attachments()->create([
                    'filename' => Str::limit($a['filename'], 200, ''),
                    'content_type' => $a['content_type'],
                    'content_id' => $a['content_id'],
                    'inline' => $a['inline'],
                    'size' => strlen($a['content']),
                    'path' => $path,
                ]);
            }
            $inbox->forceFill(['last_message_at' => now()])->save();

            return $message;
        });

        $inbox->trim();
        // Link checks can take a few seconds, so they run after the app gets its reply.
        defer(fn () => $this->checker->run($message->fresh()));

        return $message;
    }

    private function address(mixed $a): Address
    {
        if (is_array($a)) {
            return new Address((string) $a['email'], (string) ($a['name'] ?? ''));
        }

        return Address::create((string) $a);
    }

    /** @return array{email: string, name: ?string} */
    private function toArray(Address $a): array
    {
        return ['email' => strtolower($a->getAddress()), 'name' => $a->getName() ?: null];
    }
}
