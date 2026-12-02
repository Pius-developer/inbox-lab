<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inbox;
use App\Models\Message;
use App\Services\Mail\Capture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The API apps use: send test emails in, and read them back (handy in automated tests). */
class CaptureController extends Controller
{
    private const ADDRESS = ['required', 'array:email,name'];

    public function send(Request $request, Capture $capture): JsonResponse
    {
        // "to" etc. may be a single address or a list; addresses may be "a@b.com", "Ada <a@b.com>" or {email, name}.
        $in = $request->all();
        foreach (['to', 'cc', 'bcc'] as $f) {
            if (isset($in[$f]) && (is_string($in[$f]) || isset($in[$f]['email']))) {
                $in[$f] = [$in[$f]];
            }
        }
        $request->replace($in);
        $data = $request->validate([
            'from' => ['required'],
            'to' => ['required', 'array', 'min:1', 'max:50'],
            'cc' => ['nullable', 'array', 'max:50'],
            'bcc' => ['nullable', 'array', 'max:50'],
            'reply_to' => ['nullable'],
            'subject' => ['nullable', 'string', 'max:998'],
            'html' => ['nullable', 'string', 'max:5000000', 'required_without:text'],
            'text' => ['nullable', 'string', 'max:5000000'],
            'headers' => ['nullable', 'array', 'max:50'],
            'headers.*' => ['string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:20'],
            'attachments.*.filename' => ['required_without:attachments.*.content_id', 'string', 'max:200'],
            'attachments.*.content' => ['required', 'string'],
            'attachments.*.content_type' => ['nullable', 'string', 'max:100'],
            'attachments.*.content_id' => ['nullable', 'string', 'max:200'],
        ]);
        foreach (['from', 'reply_to', ...array_map(fn ($i) => "to.$i", array_keys($data['to']))] as $key) {
            $value = data_get($data, $key);
            if ($value !== null && ! $this->validAddress($value)) {
                return response()->json(['message' => "\"{$key}\" isn't a valid email address.", 'errors' => [$key => ['Invalid email address.']]], 422);
            }
        }

        $message = $capture->fromFields($this->inbox($request), $data);

        return response()->json(['id' => $message->id, 'url' => route('inboxes.show', [$message->inbox_id, $message->id])], 201);
    }

    /** A raw MIME email in the body (Content-Type: message/rfc822), e.g. from Laravel's or Nodemailer's raw output. */
    public function raw(Request $request, Capture $capture): JsonResponse
    {
        $raw = $request->isJson() ? (string) $request->input('raw') : $request->getContent();
        if (trim($raw) === '' || ! str_contains($raw, ':')) {
            return response()->json(['message' => 'Send the whole email (headers and body) as the request body.'], 422);
        }
        if (strlen($raw) > 10_000_000) {
            return response()->json(['message' => 'Emails over 10 MB are refused.'], 413);
        }
        $message = $capture->fromRaw($this->inbox($request), $raw);

        return response()->json(['id' => $message->id, 'url' => route('inboxes.show', [$message->inbox_id, $message->id])], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = min(100, max(1, (int) $request->query('limit', 20)));
        $q = $this->inbox($request)->messages()->latest('id');
        if ($to = $request->query('to')) {
            $q->where('to', 'like', '%'.strtolower((string) $to).'%');
        }
        if ($subject = $request->query('subject')) {
            $q->where('subject', 'like', '%'.$subject.'%');
        }

        return response()->json(['data' => $q->limit($limit)->get()->map(fn (Message $m) => $this->full($m, false))]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $m = $this->inbox($request)->messages()->findOrFail($id);

        return response()->json($this->full($m, true));
    }

    public function clear(Request $request): JsonResponse
    {
        $n = 0;
        $this->inbox($request)->messages()->each(function (Message $m) use (&$n) {
            $m->delete();
            $n++;
        });

        return response()->json(['deleted' => $n]);
    }

    private function inbox(Request $request): Inbox
    {
        return $request->attributes->get('inbox');
    }

    private function validAddress(mixed $a): bool
    {
        $email = is_array($a) ? ($a['email'] ?? '') : (preg_match('/<([^>]+)>/', (string) $a, $m) ? $m[1] : (string) $a);

        return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @return array<string, mixed> */
    private function full(Message $m, bool $withRaw): array
    {
        return [
            'id' => $m->id,
            'subject' => $m->subject,
            'from' => ['email' => $m->from_email, 'name' => $m->from_name],
            'to' => $m->to,
            'cc' => $m->cc ?? [],
            'bcc' => $m->bcc ?? [],
            'html' => $m->html,
            'text' => $m->text,
            'headers' => $m->headers,
            'spam_score' => $m->spam_score,
            'checked' => $m->checked_at !== null,
            'report' => $m->report,
            'created_at' => $m->created_at->toIso8601String(),
        ] + ($withRaw ? ['raw' => $m->raw] : []);
    }
}
