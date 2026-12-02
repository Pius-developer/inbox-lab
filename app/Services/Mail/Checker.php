<?php

namespace App\Services\Mail;

use App\Models\Message;

/** Runs every check on an email and saves the report. */
class Checker
{
    public function __construct(private SpamAnalyzer $spam, private LinkChecker $links, private ClientSupport $clients) {}

    public function run(Message $message): Message
    {
        $doc = new HtmlDoc((string) $message->html);
        $spam = $this->spam->analyze($message, $doc);
        $cids = $message->attachments()->whereNotNull('content_id')->pluck('size', 'content_id')->all();
        $media = $message->html ? $this->links->check($doc->links(), $doc->images(), $cids) : ['links' => [], 'images' => []];
        $support = $message->html ? $this->clients->analyze($doc) : null;

        $message->forceFill([
            'spam_score' => $spam['score'],
            'report' => [
                'spam' => $spam + ['threshold' => SpamAnalyzer::THRESHOLD],
                'links' => $media['links'],
                'images' => $media['images'],
                'support' => $support,
                'counts' => [
                    'broken_links' => count(array_filter($media['links'], fn ($l) => $l['status'] === 'broken' || $l['status'] === 'error')),
                    'image_issues' => count(array_filter($media['images'], fn ($i) => $i['issues'] || $i['status'] === 'broken' || $i['status'] === 'error')),
                    'support_issues' => $support ? count(array_filter($support['works'], fn ($w) => $w !== 'good')) : 0,
                ],
            ],
            'checked_at' => now(),
        ])->save();

        return $message;
    }
}
