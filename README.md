# Inbox Lab

![Inbox Lab](docs/flyer.png)

**See every email your app sends, before your users do.**

Inbox Lab is a test inbox for developers. Point your app's local or staging mail at an inbox instead
of real people; every email lands there and gets checked:

- **Spam risk** – a score built from rules like the ones spam filters use (shouting subjects, link
  shorteners, link text that names one site but goes to another, HTML with no plain-text part, missing
  unsubscribe for bulk mail…), each with the fix.
- **Links and images** – every link and image is opened once. Broken pages, redirects, links to
  `localhost`, images with no alt text, oversized files and `http://` images are flagged.
- **Email app support** – which of Apple Mail, Gmail, Outlook (Windows), Outlook.com and Yahoo Mail
  will break the layout (flexbox, grid, `max-width`, SVG, forms…), plus Gmail's 102 KB clipping limit.
- **Preview** at desktop, tablet and phone widths, and in forced dark mode.
- **Source, headers, plain text and attachments**, and a download as `.eml`.

Day 11 of **The Daily Ship**, one product a day by [Ejike Pius](https://x.com/ejike_pius).

## Stack

Laravel 13 · React 19 with Inertia · TypeScript · Tailwind CSS 4 · SQLite · Pest

## How it works

```
your app ──POST /api/v1/send (JSON)──────┐
         ──POST /api/v1/send/raw (MIME)──┤
                                         ▼
                        Capture ─► MimeParser ─► messages + attachments
                                         │
                           (after the response is sent)
                                         ▼
               Checker ─► SpamAnalyzer · LinkChecker · ClientSupport ─► report
                                         │
                React inbox (polls every 4 s) ◄── Inertia ◄── InboxController
```

- `app/Services/Mail/MimeParser.php` reads raw emails: nested multipart, base64, quoted-printable,
  RFC 2047 encoded headers, RFC 2231 file names and other charsets. No library needed.
- `app/Services/Mail/LinkChecker.php` fetches untrusted URLs safely: hosts are resolved first,
  private and reserved IP ranges are refused, the request is pinned to the checked IP
  (`CURLOPT_RESOLVE`, so DNS can't change in between) and redirects are reported, not followed.
- The email preview is served from a **signed, expiring URL** into a **sandboxed iframe** with a strict
  Content-Security-Policy: images and styles load, scripts, forms and frames don't.
- API keys (`il_…`) are stored encrypted for display, matched by SHA-256 hash, rate-limited per inbox,
  and wrong-key attempts are throttled per IP.
- Old emails are pruned by `model:prune` according to each inbox's retention period (1–30 days).

## Run it locally

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer run dev
```

Open http://localhost:8000, sign up, create an inbox (it comes with a sample email), then send one:

```bash
curl http://localhost:8000/api/v1/send \
  -H "Authorization: Bearer il_your_inbox_key" \
  -H "Content-Type: application/json" \
  -d '{"from":"Acme <hello@acme.dev>","to":"ada@example.com","subject":"Hi","html":"<p>Hello</p>"}'
```

Full API reference: `/docs` in the app.

## Tests

```bash
php artisan test
```

63 tests: the capture API, MIME parsing, every check, SSRF protection, privacy between accounts and
inboxes, the signed preview, key rotation, auto-delete and attachment clean-up.

## Notes

`composer.json` pins the platform to PHP 8.3 so the dependencies run on shared hosting with PHP 8.3 or
newer.
