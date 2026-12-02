<?php

use App\Models\Inbox;
use App\Models\Message;
use App\Models\User;
use App\Services\Mail\LinkChecker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutDefer();
    $this->app->instance(LinkChecker::class, new LinkChecker(fn () => ['93.184.215.14']));
    Http::fake(['*' => Http::response('', 404)]);
});

it('creates an inbox with a sample email that has been checked', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/inboxes', ['name' => 'Staging'])->assertRedirect();

    $inbox = $user->inboxes()->first();
    expect($inbox->name)->toBe('Staging')->and($inbox->token)->toStartWith('il_');
    $m = $inbox->messages()->first();
    expect($m->source)->toBe('sample')->and($m->attachments()->count())->toBe(1)->and($m->checked_at)->not->toBeNull();

    $this->actingAs($user)->get("/inboxes/{$inbox->id}/{$m->id}")
        ->assertInertia(fn (Assert $page) => $page->component('inboxes/show')
            ->has('messages', 1)
            ->where('message.subject', 'Order #1042 has shipped')
            ->where('message.report.counts.broken_links', fn ($n) => $n >= 1));
    expect($m->fresh()->read_at)->not->toBeNull();
});

it('hides other people\'s inboxes and emails', function () {
    $inbox = Inbox::factory()->create();
    $m = $inbox->messages()->create(['to' => [], 'headers' => [], 'raw' => 'x', 'subject' => 's']);
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get("/inboxes/{$inbox->id}")->assertNotFound();
    $this->actingAs($stranger)->get("/inboxes/{$inbox->id}/settings")->assertNotFound();
    $this->actingAs($stranger)->delete("/messages/{$m->id}")->assertNotFound();
    $this->actingAs($stranger)->get("/messages/{$m->id}/eml")->assertNotFound();
});

it('serves the preview only through a signed link, with no scripts allowed', function () {
    $inbox = Inbox::factory()->create();
    $m = $inbox->messages()->create(['to' => [], 'headers' => [], 'raw' => 'x', 'subject' => 's', 'html' => '<html><head></head><body>Hi<script>alert(1)</script></body></html>']);
    $this->get("/preview/{$m->id}")->assertForbidden();
    $res = $this->get(URL::temporarySignedRoute('messages.preview', now()->addHour(), ['message' => $m->id, 'dark' => 1]))->assertOk();
    expect($res->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")->not->toContain('script-src');
    expect($res->getContent())->toContain('invert(1)');
});

it('rotates the API key', function () {
    $inbox = Inbox::factory()->create();
    $old = $inbox->token;
    $this->actingAs($inbox->user)->post("/inboxes/{$inbox->id}/key")->assertRedirect();
    expect($inbox->fresh()->token)->not->toBe($old)->and(Inbox::findByToken($old))->toBeNull();
});

it('deletes emails older than the inbox keeps them', function () {
    $inbox = Inbox::factory()->create(['retention_days' => 3]);
    $old = $inbox->messages()->create(['to' => [], 'headers' => [], 'raw' => 'x', 'subject' => 'old']);
    $old->forceFill(['created_at' => now()->subDays(4)])->save();
    $inbox->messages()->create(['to' => [], 'headers' => [], 'raw' => 'x', 'subject' => 'new']);

    $this->artisan('model:prune', ['--model' => [Message::class]])->assertSuccessful();
    expect($inbox->messages()->pluck('subject')->all())->toBe(['new']);
});

it('removes attachment files when an account is deleted', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post('/inboxes', ['name' => 'Staging']);
    $m = $user->inboxes()->first()->messages()->first();
    Storage::disk('local')->assertExists("attachments/{$m->id}/0");

    $user->delete();
    Storage::disk('local')->assertMissing("attachments/{$m->id}/0");
    expect(Message::count())->toBe(0);
});
