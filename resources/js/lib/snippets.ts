/** Copy-paste code for sending to an inbox, filled in with the real endpoint and key. */
export function snippets(endpoint: string, key: string): Record<string, string> {
    return {
        cURL: `curl ${endpoint}/send \\
  -H "Authorization: Bearer ${key}" \\
  -H "Content-Type: application/json" \\
  -d '{
    "from": "Acme <hello@acme.dev>",
    "to": "ada@example.com",
    "subject": "Welcome to Acme",
    "html": "<h1>Hi Ada</h1><p>Thanks for joining.</p>",
    "text": "Hi Ada. Thanks for joining."
  }'`,

        Laravel: `// 1. app/Mail/InboxLabTransport.php
namespace App\\Mail;

use Illuminate\\Support\\Facades\\Http;
use Symfony\\Component\\Mailer\\SentMessage;
use Symfony\\Component\\Mailer\\Transport\\AbstractTransport;

class InboxLabTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        Http::withToken(config('services.inboxlab.key'))
            ->withBody($message->toString(), 'message/rfc822')
            ->post('${endpoint}/send/raw')
            ->throw();
    }

    public function __toString(): string
    {
        return 'inboxlab';
    }
}

// 2. AppServiceProvider::boot()
Mail::extend('inboxlab', fn () => new \\App\\Mail\\InboxLabTransport());

// 3. config/mail.php → 'mailers'
'inboxlab' => ['transport' => 'inboxlab'],

// 4. config/services.php
'inboxlab' => ['key' => env('INBOXLAB_KEY')],

// 5. .env (only on local and staging!)
MAIL_MAILER=inboxlab
INBOXLAB_KEY=${key}`,

        'Node.js': `// Works with Nodemailer too: build the message, then post it.
const res = await fetch('${endpoint}/send', {
  method: 'POST',
  headers: {
    Authorization: 'Bearer ${key}',
    'Content-Type': 'application/json',
  },
  body: JSON.stringify({
    from: 'Acme <hello@acme.dev>',
    to: ['ada@example.com'],
    subject: 'Your login code',
    html: '<p>Your code is <b>482913</b></p>',
    text: 'Your code is 482913',
  }),
});
console.log(await res.json()); // { id, url }`,

        PHP: `$ch = curl_init('${endpoint}/send');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ${key}',
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'from' => 'Acme <hello@acme.dev>',
        'to' => 'ada@example.com',
        'subject' => 'Reset your password',
        'html' => '<p><a href="https://acme.dev/reset/abc">Reset it here</a></p>',
    ]),
]);
echo curl_exec($ch);`,

        Python: `import requests

r = requests.post(
    "${endpoint}/send",
    headers={"Authorization": "Bearer ${key}"},
    json={
        "from": "Acme <hello@acme.dev>",
        "to": "ada@example.com",
        "subject": "Your invoice",
        "text": "Invoice #1042 is attached.",
    },
)
print(r.json())`,
    };
}
