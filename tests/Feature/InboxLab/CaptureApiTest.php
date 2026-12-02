<?php

use App\Models\Inbox;
use App\Models\Message;
use App\Services\Mail\LinkChecker;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutDefer();
    // Every host "resolves" to a public address, and the internet is faked.
    $this->app->instance(LinkChecker::class, new LinkChecker(fn () => ['93.184.215.14']));
    Http::fake([
        'https://example.com/missing' => Http::response('', 404),
        'https://example.com/old' => Http::response('', 301, ['Location' => 'https://example.com/new']),
        '*' => Http::response('ok', 200, ['Content-Length' => '2']),
    ]);
    $this->inbox = Inbox::factory()->create();
    $this->key = $this->inbox->token;
});

function sendEmail(array $body, ?string $key = null)
{
    return test()->withToken($key ?? test()->key)->postJson('/api/v1/send', $body);
}

it('refuses requests without a valid key', function () {
    $this->postJson('/api/v1/send', ['from' => 'a@b.com'])->assertUnauthorized();
    $this->withToken('il_wrong')->postJson('/api/v1/send', [])->assertUnauthorized();
});

it('captures an email sent as JSON and runs the checks', function () {
    $res = sendEmail([
        'from' => 'Ada <ada@acme.dev>',
        'to' => 'bob@example.com',
        'bcc' => ['audit@acme.dev'],
        'subject' => 'Welcome to Acme',
        'html' => '<p>Hello</p><a href="https://example.com/missing">Docs</a> <a href="https://example.com/old">Old</a> <a href="http://localhost:3000/x">Local</a><img src="https://example.com/a.png">',
        'text' => 'Hello',
    ])->assertCreated();

    $m = Message::findOrFail($res->json('id'));
    expect($m->from_email)->toBe('ada@acme.dev')
        ->and($m->from_name)->toBe('Ada')
        ->and($m->to)->toBe([['email' => 'bob@example.com', 'name' => null]])
        ->and($m->bcc)->toBe([['email' => 'audit@acme.dev', 'name' => null]])
        ->and($m->html)->toContain('Hello')
        ->and($m->raw)->toContain('Subject: Welcome to Acme')
        ->and($m->checked_at)->not->toBeNull();

    $links = collect($m->report['links'])->keyBy('url');
    expect($links['https://example.com/missing']['status'])->toBe('broken')
        ->and($links['https://example.com/missing']['code'])->toBe(404)
        ->and($links['https://example.com/old']['status'])->toBe('warn')
        ->and($links['https://example.com/old']['note'])->toContain('https://example.com/new')
        ->and($links['http://localhost:3000/x']['status'])->toBe('broken');
    expect($m->report['images'][0]['issues'])->toContain('No alt text');
    // localhost was never requested
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'localhost'));
});

it('captures a raw MIME email', function () {
    $raw = "From: shop@acme.dev\r\nTo: you@example.com\r\nSubject: Raw one\r\nContent-Type: text/plain\r\n\r\nPlain body\r\n";
    $res = $this->withToken($this->key)->call('POST', '/api/v1/send/raw', [], [], [], ['CONTENT_TYPE' => 'message/rfc822', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->key], $raw)->assertCreated();
    $m = Message::find($res->json('id'));
    expect($m->subject)->toBe('Raw one')->and($m->text)->toBe('Plain body')->and($m->source)->toBe('raw');
});

it('rejects bad addresses and empty bodies', function () {
    sendEmail(['from' => 'not-an-email', 'to' => 'a@b.com', 'text' => 'x'])->assertStatus(422);
    sendEmail(['from' => 'a@b.com', 'to' => 'b@c.com'])->assertStatus(422)->assertJsonValidationErrors('html');
});

it('lets tests read emails back, filtered, and clear the inbox', function () {
    sendEmail(['from' => 'a@acme.dev', 'to' => 'one@example.com', 'subject' => 'Reset your password', 'text' => 'Code 1234']);
    sendEmail(['from' => 'a@acme.dev', 'to' => 'two@example.com', 'subject' => 'Welcome', 'text' => 'Hi']);

    $this->withToken($this->key)->getJson('/api/v1/messages?to=one@example.com')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject', 'Reset your password');
    $id = $this->withToken($this->key)->getJson('/api/v1/messages')->json('data.0.id');
    $this->withToken($this->key)->getJson("/api/v1/messages/{$id}")->assertOk()->assertJsonStructure(['raw', 'report']);
    $this->withToken($this->key)->deleteJson('/api/v1/messages')->assertJson(['deleted' => 2]);
});

it('keeps each inbox private to its own key', function () {
    sendEmail(['from' => 'a@acme.dev', 'to' => 'x@example.com', 'text' => 'secret']);
    $other = Inbox::factory()->create();
    $id = Message::first()->id;
    $this->withToken($other->token)->getJson("/api/v1/messages/{$id}")->assertNotFound();
    $this->withToken($other->token)->getJson('/api/v1/messages')->assertJsonCount(0, 'data');
});

it('slows down anyone guessing keys', function () {
    foreach (range(1, 20) as $i) {
        $this->withToken('il_guess'.$i)->postJson('/api/v1/send', [])->assertUnauthorized();
    }
    $this->withToken('il_guess21')->postJson('/api/v1/send', [])->assertStatus(429);
});

it('drops the oldest emails when an inbox is full', function () {
    $this->inbox->forceFill(['max_messages' => 2])->save();
    foreach (['One', 'Two', 'Three'] as $s) {
        sendEmail(['from' => 'a@acme.dev', 'to' => 'x@example.com', 'subject' => $s, 'text' => 'x']);
    }
    expect($this->inbox->messages()->pluck('subject')->all())->toBe(['Two', 'Three']);
});
