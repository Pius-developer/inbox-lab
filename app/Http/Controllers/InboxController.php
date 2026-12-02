<?php

namespace App\Http\Controllers;

use App\Models\Inbox;
use App\Models\Message;
use App\Services\Mail\Capture;
use App\Services\Mail\SampleEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InboxController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $inboxes = $request->user()->inboxes()->withCount('messages')->orderBy('name')->get();

        return Inertia::render('inboxes/index', [
            'inboxes' => $inboxes->map(fn (Inbox $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'messages_count' => $i->messages_count,
                'unread_count' => $i->messages()->whereNull('read_at')->count(),
                'last_message_at' => $i->last_message_at?->toIso8601String(),
                'retention_days' => $i->retention_days,
            ]),
        ]);
    }

    public function store(Request $request, Capture $capture): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        abort_if($request->user()->inboxes()->count() >= 20, 422, 'You can have up to 20 inboxes.');

        $inbox = new Inbox(['name' => $data['name']]);
        $inbox->user()->associate($request->user());
        $inbox->rotateToken();
        $inbox->save();

        // A first email, so the new inbox isn't empty and shows what the checks do.
        $sample = $capture->fromFields($inbox, SampleEmail::fields($request->user()->email));
        $sample->forceFill(['source' => 'sample'])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inbox created. We added a sample email so you can see the checks.']);

        return to_route('inboxes.show', [$inbox, $sample]);
    }

    public function show(Request $request, Inbox $inbox, ?Message $message = null): Response
    {
        $this->authorizeInbox($request, $inbox);
        if ($message) {
            abort_unless($message->inbox_id === $inbox->id, 404);
            if ($message->read_at === null) {
                $message->forceFill(['read_at' => now()])->save();
            }
        }

        $messages = $inbox->messages()->withCount('attachments')->latest('id')->limit(200)->get();

        return Inertia::render('inboxes/show', [
            'inbox' => $this->inboxProps($inbox),
            'messages' => $messages->map->summary(),
            'message' => $message ? $this->detail($message) : null,
            'inboxes' => $request->user()->inboxes()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function settings(Request $request, Inbox $inbox): Response
    {
        $this->authorizeInbox($request, $inbox);

        return Inertia::render('inboxes/settings', [
            'inbox' => $this->inboxProps($inbox) + ['token' => $inbox->token, 'retention_choices' => Inbox::RETENTION_CHOICES],
            'endpoint' => url('/api/v1'),
        ]);
    }

    public function update(Request $request, Inbox $inbox): RedirectResponse
    {
        $this->authorizeInbox($request, $inbox);
        $inbox->update($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'retention_days' => ['required', 'integer', Rule::in(Inbox::RETENTION_CHOICES)],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inbox saved.']);

        return back();
    }

    public function rotate(Request $request, Inbox $inbox): RedirectResponse
    {
        $this->authorizeInbox($request, $inbox);
        $inbox->rotateToken();
        $inbox->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'New API key made. The old one stopped working.']);

        return back();
    }

    public function sample(Request $request, Inbox $inbox, Capture $capture): RedirectResponse
    {
        $this->authorizeInbox($request, $inbox);
        $message = $capture->fromFields($inbox, SampleEmail::fields($request->user()->email));
        $message->forceFill(['source' => 'sample'])->save();

        return to_route('inboxes.show', [$inbox, $message]);
    }

    public function clear(Request $request, Inbox $inbox): RedirectResponse
    {
        $this->authorizeInbox($request, $inbox);
        $inbox->messages()->each(fn (Message $m) => $m->delete());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inbox emptied.']);

        return to_route('inboxes.show', $inbox);
    }

    public function destroy(Request $request, Inbox $inbox): RedirectResponse
    {
        $this->authorizeInbox($request, $inbox);
        $inbox->messages()->each(fn (Message $m) => $m->delete());
        $inbox->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inbox deleted.']);

        return to_route('inboxes.index');
    }

    private function authorizeInbox(Request $request, Inbox $inbox): void
    {
        abort_unless($inbox->user_id === $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function inboxProps(Inbox $inbox): array
    {
        return [
            'id' => $inbox->id,
            'name' => $inbox->name,
            'retention_days' => $inbox->retention_days,
            'max_messages' => $inbox->max_messages,
            'messages_count' => $inbox->messages()->count(),
            'key_hint' => 'il_'.str_repeat('•', 6).substr($inbox->token, -4),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Message $m): array
    {
        $attachments = $m->attachments()->get();

        return $m->summary() + [
            'from_name' => $m->from_name,
            'to_list' => $m->to,
            'cc' => $m->cc ?? [],
            'bcc' => $m->bcc ?? [],
            'reply_to' => $m->reply_to,
            'text' => $m->text,
            'has_html' => $m->html !== null && $m->html !== '',
            'headers' => $m->headers,
            'raw' => mb_strlen($m->raw) > 400_000 ? mb_substr($m->raw, 0, 400_000)."\n\n[… cut at 400 KB. Download the .eml for the full source.]" : $m->raw,
            'size' => $m->size,
            'report' => $m->report,
            'checked_at' => $m->checked_at?->toIso8601String(),
            'preview_url' => URL::temporarySignedRoute('messages.preview', now()->addHours(2), ['message' => $m->id]),
            'preview_dark_url' => URL::temporarySignedRoute('messages.preview', now()->addHours(2), ['message' => $m->id, 'dark' => 1]),
            'eml_url' => route('messages.eml', $m),
            'attachments' => $attachments->map(fn ($a) => [
                'id' => $a->id, 'filename' => $a->filename, 'content_type' => $a->content_type,
                'size' => $a->size, 'inline' => $a->inline,
                'url' => URL::temporarySignedRoute('messages.attachment', now()->addHours(2), ['message' => $m->id, 'attachment' => $a->id]),
            ]),
        ];
    }
}
