<?php

use App\Models\Message;
use App\Services\Mail\ClientSupport;
use App\Services\Mail\HtmlDoc;
use App\Services\Mail\LinkChecker;
use App\Services\Mail\SpamAnalyzer;

function msg(array $attrs): Message
{
    return new Message($attrs + ['subject' => 'Your invoice', 'to' => [['email' => 'a@b.com', 'name' => null]], 'headers' => ['Date' => 'x', 'Message-Id' => 'y'], 'from_email' => 'billing@acme.dev', 'from_name' => 'Acme']);
}

it('gives a clean transactional email a low spam score', function () {
    $m = msg(['html' => '<p>Hi Ada, your invoice for March is attached. Thanks for being a customer.</p>', 'text' => 'Hi Ada, your invoice for March is attached.']);
    $r = (new SpamAnalyzer)->analyze($m, new HtmlDoc($m->html));
    expect($r['score'])->toBeLessThan(1.0);
});

it('scores a spammy email high and says why', function () {
    $m = msg([
        'subject' => 'YOU HAVE WON A PRIZE!!!',
        'from_email' => 'promo@gmail.com',
        'html' => '<p>Congratulations, act now! Click here to claim your prize. <a href="https://bit.ly/x">paypal.com/claim</a></p><form></form>',
        'text' => null,
    ]);
    $r = (new SpamAnalyzer)->analyze($m, new HtmlDoc($m->html));
    $rules = array_column($r['findings'], 'rule');
    expect($r['score'])->toBeGreaterThanOrEqual(SpamAnalyzer::THRESHOLD)
        ->and($rules)->toContain('SUBJ_ALL_CAPS', 'SUBJ_PUNCT', 'SPAM_PHRASES', 'NO_TEXT_PART', 'URL_SHORTENER', 'LINK_MISMATCH', 'FREEMAIL_FROM', 'HTML_FORM');
});

it('flags layout that breaks in Outlook and Gmail clipping', function () {
    $html = '<style>.a{display:flex;border-radius:8px}</style><div class="a">x</div>'.str_repeat('<p>padding text</p>', 7000);
    $r = (new ClientSupport)->analyze(new HtmlDoc($html));
    expect($r['works']['outlook'])->toBe('breaks')
        ->and($r['works']['apple'])->toBe('good')
        ->and($r['works']['gmail'])->toBe('check')
        ->and($r['works']['outlookcom'])->toBe('check')
        ->and($r['clipped'])->toBeTrue()
        ->and(array_column($r['features'], 'name'))->toContain('Flexbox (display: flex)', 'Rounded corners (border-radius)');
});

it('treats lost decoration as a difference, not a breakage', function () {
    $r = (new ClientSupport)->analyze(new HtmlDoc('<div style="box-shadow:0 1px 2px #000;border-radius:4px">x</div>'));
    expect($r['works']['gmail'])->toBe('check')->and($r['works']['outlook'])->toBe('check')->and($r['works']['apple'])->toBe('good');
});

it('never fetches private or local addresses', function () {
    $checker = new LinkChecker(fn (string $host) => $host === 'internal.acme.dev' ? ['10.0.0.5'] : ['169.254.169.254']);
    $r = $checker->check([
        ['href' => 'http://internal.acme.dev/admin', 'text' => 'x'],
        ['href' => 'http://metadata.example/latest', 'text' => 'y'],
        ['href' => 'http://127.0.0.1/', 'text' => 'z'],
        ['href' => 'mailto:hi@acme.dev', 'text' => 'mail'],
    ], []);
    expect(array_column($r['links'], 'status'))->toBe(['broken', 'broken', 'broken', 'skipped']);
});
