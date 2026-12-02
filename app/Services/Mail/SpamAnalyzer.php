<?php

namespace App\Services\Mail;

use App\Models\Message;

/**
 * A spam-risk score built from rules like the ones spam filters use (SpamAssassin style):
 * every problem adds points, and 5 or more means the email is likely to land in spam.
 * Each finding says what was found and how to fix it.
 */
class SpamAnalyzer
{
    public const THRESHOLD = 5.0;

    private const SPAM_WORDS = [
        'act now', 'urgent', 'winner', 'you have won', 'congratulations', 'free money', '100% free', 'risk-free',
        'guaranteed', 'no cost', 'cash bonus', 'click here', 'buy now', 'limited time', 'once in a lifetime',
        'earn extra cash', 'double your', 'miracle', 'no credit check', 'lowest price', 'order now', 'special promotion',
        'crypto giveaway', 'claim your prize', 'dear friend', 'this is not spam', 'wire transfer', 'investment opportunity',
    ];

    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 'goo.gl', 't.co', 'ow.ly', 'is.gd', 'buff.ly', 'cutt.ly', 'rebrand.ly', 'shorturl.at'];

    private const FREE_MAIL = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'aol.com', 'icloud.com', 'ymail.com', 'proton.me'];

    /** @return array{score: float, findings: list<array{rule: string, points: float, title: string, fix: string}>} */
    public function analyze(Message $m, HtmlDoc $doc): array
    {
        $f = [];
        $add = function (string $rule, float $points, string $title, string $fix) use (&$f) {
            $f[] = compact('rule', 'points', 'title', 'fix');
        };
        $subject = trim($m->subject);
        $text = $m->html ? $doc->text() : (string) $m->text;
        $all = mb_strtolower($subject.' '.$text);

        // Subject line
        if ($subject === '') {
            $add('NO_SUBJECT', 1.5, 'There is no subject line', 'Add a short, specific subject. Filters and people both distrust empty subjects.');
        } else {
            $letters = preg_replace('/[^\p{L}]/u', '', $subject) ?? '';
            if (mb_strlen($letters) >= 8 && mb_strtoupper($letters) === $letters) {
                $add('SUBJ_ALL_CAPS', 1.5, 'The subject is in capital letters', 'Write it in normal sentence case.');
            }
            if (preg_match('/[!?]{2,}|\${2,}/', $subject)) {
                $add('SUBJ_PUNCT', 1.0, 'The subject has repeated "!", "?" or "$"', 'Use one punctuation mark at most.');
            }
            if (mb_strlen($subject) > 100) {
                $add('SUBJ_LONG', 0.3, 'The subject is over 100 characters', 'Most apps cut it after about 60 characters, so put the point first.');
            }
        }

        // Words spam filters look for
        $hits = array_values(array_filter(self::SPAM_WORDS, fn ($w) => str_contains($all, $w)));
        if ($hits) {
            $add('SPAM_PHRASES', min(2.5, 0.5 * count($hits)), 'Phrases common in spam: "'.implode('", "', array_slice($hits, 0, 5)).'"', 'Reword these. One alone is fine; several together raise the score.');
        }
        if (substr_count($text, '!') >= 6) {
            $add('MANY_EXCLAIM', 0.5, 'Lots of exclamation marks in the body', 'Keep them for the one thing that matters.');
        }

        // Structure
        if ($m->html && ! $m->text) {
            $add('NO_TEXT_PART', 1.0, 'HTML only, with no plain-text version', 'Send a plain-text part too. Spam filters expect both, and some people read text only.');
        }
        if ($m->html && strlen($m->html) > 0 && mb_strlen($text) < 60 && count($doc->images()) > 0) {
            $add('IMAGE_ONLY', 2.0, 'The email is mostly images with very little text', 'Put the message in real text; keep images as support. Image-only emails are a classic spam pattern.');
        }
        foreach (['script' => 'JavaScript', 'form' => 'a form', 'iframe' => 'an iframe', 'object' => 'an embedded object', 'embed' => 'an embedded object'] as $tag => $label) {
            if ($m->html && $doc->has($tag)) {
                $add('HTML_'.strtoupper($tag), 1.5, "The HTML contains {$label}", 'Email apps strip it and spam filters penalise it. Link to a web page instead.');
            }
        }
        if ($m->html && preg_match('/display\s*:\s*none|font-size\s*:\s*0(?![.\d])|visibility\s*:\s*hidden/', $doc->css)) {
            $add('HIDDEN_TEXT', 0.8, 'Some text is hidden with CSS', 'Hidden preheaders are normal, but large hidden blocks look like keyword stuffing.');
        }

        // Links
        $links = $doc->links();
        $web = array_values(array_filter($links, fn ($l) => preg_match('#^https?://#i', $l['href'])));
        if (count($web) > 25) {
            $add('MANY_LINKS', 0.8, count($web).' links in one email', 'Cut it down. Newsletters with dozens of links score worse.');
        }
        $short = array_values(array_filter($web, fn ($l) => in_array($this->host($l['href']), self::SHORTENERS, true)));
        if ($short) {
            $add('URL_SHORTENER', 1.5, 'Shortened links ('.$this->host($short[0]['href']).')', 'Use full links on your own domain. Shorteners hide where a link goes, so filters distrust them.');
        }
        foreach ($web as $l) {
            if (filter_var($this->host($l['href']), FILTER_VALIDATE_IP)) {
                $add('LINK_TO_IP', 1.5, 'A link points to a bare IP address', 'Link to a domain name instead.');
                break;
            }
        }
        foreach ($web as $l) {
            // Link text that shows one website while the link goes to another: what phishing looks like.
            if (preg_match('/\b((?:[a-z0-9-]+\.)+[a-z]{2,})\b/i', $l['text'], $mm) && str_contains($mm[1], '.')) {
                $shown = $this->root(strtolower($mm[1]));
                $real = $this->root($this->host($l['href']));
                if ($real !== '' && $shown !== $real && ! str_contains($shown, '@')) {
                    $add('LINK_MISMATCH', 1.5, "A link says \"{$mm[1]}\" but goes to {$real}", 'Make the link text match where it goes, or use words instead of a web address.');
                    break;
                }
            }
        }

        // Sender and headers
        $h = $m->headers;
        $fromDomain = $m->from_email ? strtolower(substr(strrchr($m->from_email, '@') ?: '', 1)) : '';
        if (! $m->from_email) {
            $add('NO_FROM', 2.0, 'There is no From address', 'Set a From address on your own domain.');
        } elseif (in_array($fromDomain, self::FREE_MAIL, true)) {
            $add('FREEMAIL_FROM', 1.0, "Sent from a {$fromDomain} address", "If your server sends this, {$fromDomain}'s DMARC policy will fail it. Send from your own domain.");
        }
        if ($m->from_email && ! $m->from_name) {
            $add('NO_FROM_NAME', 0.2, 'The From address has no name', 'Add a name people recognise, like "Ada from Acme".');
        }
        if (! isset($h['Date'])) {
            $add('NO_DATE', 0.5, 'No Date header', 'Your mail library normally adds it; check how the email is built.');
        }
        if (! isset($h['Message-Id'])) {
            $add('NO_MESSAGE_ID', 0.5, 'No Message-ID header', 'Your mail library normally adds it; check how the email is built.');
        }
        $bulk = count($m->to ?? []) + count($m->cc ?? []) + count($m->bcc ?? []) > 1 || isset($h['Precedence']);
        if (! isset($h['List-Unsubscribe']) && ! str_contains($all, 'unsubscribe') && ($bulk || count($web) > 3)) {
            $add('NO_UNSUBSCRIBE', 1.0, 'No unsubscribe link or List-Unsubscribe header', 'Gmail and Yahoo require one-click unsubscribe for bulk senders. Add both.');
        }

        // Images
        $noAlt = array_filter($doc->images(), fn ($i) => $i['alt'] === null);
        if ($noAlt) {
            $add('IMG_NO_ALT', min(0.6, 0.2 * count($noAlt)), count($noAlt).' image'.(count($noAlt) > 1 ? 's have' : ' has').' no alt text', 'Add alt text: many apps block images until the reader allows them.');
        }

        $score = round(array_sum(array_column($f, 'points')), 1);
        usort($f, fn ($a, $b) => $b['points'] <=> $a['points']);

        return ['score' => $score, 'findings' => $f];
    }

    private function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** example.co.uk, mail.example.com → example.com */
    private function root(string $host): string
    {
        $parts = explode('.', preg_replace('/^www\./', '', $host) ?? $host);
        $n = count($parts);
        if ($n <= 2) {
            return implode('.', $parts);
        }
        $two = in_array($parts[$n - 2], ['co', 'com', 'org', 'net', 'gov', 'ac', 'edu'], true);

        return implode('.', array_slice($parts, $two ? -3 : -2));
    }
}
