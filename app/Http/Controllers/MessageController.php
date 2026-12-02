<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\MessageAttachment;
use App\Services\Mail\Checker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageController extends Controller
{
    /**
     * The email's HTML for the preview frame. It is loaded through a signed link inside a sandboxed
     * iframe, with a Content-Security-Policy that allows images and styles but no scripts, forms or frames.
     */
    public function preview(Request $request, Message $message): Response
    {
        $html = (string) $message->html;
        if ($html === '') {
            $html = '<pre style="white-space:pre-wrap;font:14px/1.5 ui-monospace,monospace;margin:16px">'.e((string) $message->text).'</pre>';
        }

        // Images attached to the email (src="cid:…") are swapped for signed links to the attachment.
        foreach ($message->attachments()->whereNotNull('content_id')->get() as $a) {
            $url = URL::temporarySignedRoute('messages.attachment', now()->addHours(2), ['message' => $message->id, 'attachment' => $a->id]);
            $html = str_ireplace(['cid:'.$a->content_id, 'cid:&lt;'.$a->content_id.'&gt;'], $url, $html);
        }

        $extra = '<base target="_blank">';
        if ($request->boolean('dark')) {
            // What apps that force dark mode (Gmail and Outlook apps) roughly do: invert colours, keep photos.
            $extra .= '<style>html{background:#fff;filter:invert(1) hue-rotate(180deg)}img,video,picture,[style*="background-image"]{filter:invert(1) hue-rotate(180deg)}</style>';
        }
        $html = preg_match('/<head[^>]*>/i', $html)
            ? preg_replace('/<head([^>]*)>/i', '<head$1>'.$extra, $html, 1)
            : $extra.$html;

        return response((string) $html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'none'; img-src * data: blob:; style-src 'unsafe-inline' *; font-src * data:; media-src *; base-uri 'self'; form-action 'none'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    public function attachment(Message $message, MessageAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message_id === $message->id, 404);
        $inline = str_starts_with($attachment->content_type, 'image/') && ! str_contains($attachment->content_type, 'svg');

        return Storage::disk('local')->response($attachment->path, $attachment->filename, [
            'Content-Type' => $inline ? $attachment->content_type : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    public function eml(Request $request, Message $message): Response
    {
        $this->authorizeMessage($request, $message);
        $name = preg_replace('/[^\w\- ]+/', '', $message->subject ?: 'email') ?: 'email';

        return response($message->raw, 200, [
            'Content-Type' => 'message/rfc822',
            'Content-Disposition' => 'attachment; filename="'.trim(mb_substr($name, 0, 60)).'.eml"',
        ]);
    }

    public function recheck(Request $request, Message $message, Checker $checker): RedirectResponse
    {
        $this->authorizeMessage($request, $message);
        $checker->run($message);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Checks run again.']);

        return back();
    }

    public function destroy(Request $request, Message $message): RedirectResponse
    {
        $this->authorizeMessage($request, $message);
        $inbox = $message->inbox_id;
        $message->delete();

        return to_route('inboxes.show', $inbox);
    }

    private function authorizeMessage(Request $request, Message $message): void
    {
        abort_unless($message->inbox?->user_id === $request->user()->id, 404);
    }
}
