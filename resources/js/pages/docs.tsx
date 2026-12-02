import { Head } from '@inertiajs/react';
import { CodeBlock } from '@/components/code-block';
import { SiteFooter, SiteHeader } from '@/components/site-chrome';

const BASE = typeof window !== 'undefined' ? `${window.location.origin}/api/v1` : '/api/v1';

const SECTIONS = [
    ['auth', 'Authentication'],
    ['send', 'Send an email'],
    ['raw', 'Send a raw email'],
    ['list', 'List emails'],
    ['get', 'Get one email'],
    ['clear', 'Empty the inbox'],
    ['report', 'The check report'],
    ['limits', 'Limits and errors'],
] as const;

export default function Docs() {
    return (
        <>
            <Head title="API docs" />
            <div className="min-h-screen bg-background">
                <SiteHeader />
                <div className="mx-auto grid max-w-6xl gap-10 px-5 pt-6 pb-24 lg:grid-cols-[13rem_1fr]">
                    <nav className="hidden lg:block">
                        <ul className="sticky top-6 grid gap-1 text-sm">
                            {SECTIONS.map(([id, label]) => (
                                <li key={id}>
                                    <a href={`#${id}`} className="block rounded-md px-3 py-1.5 text-muted-foreground hover:bg-muted hover:text-foreground">{label}</a>
                                </li>
                            ))}
                        </ul>
                    </nav>

                    <main className="min-w-0 max-w-3xl">
                        <h1 className="font-display text-4xl font-bold tracking-tight">API docs</h1>
                        <p className="mt-3 text-lg text-muted-foreground">
                            One small JSON API. Send emails into an inbox, and read them back, for
                            example from your automated tests. Every endpoint lives under{' '}
                            <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-[0.9em]">{BASE}</code>.
                        </p>

                        <Section id="auth" title="Authentication">
                            <p>
                                Each inbox has its own API key, starting with <C>il_</C>. Find it in the
                                inbox’s settings and send it as a bearer token. A key only ever sees its
                                own inbox.
                            </p>
                            <CodeBlock samples={{ Header: 'Authorization: Bearer il_your_inbox_key' }} />
                        </Section>

                        <Section id="send" title="Send an email" method="POST" path="/send">
                            <p>Send the parts of an email as JSON. We build a real MIME message from it, so the Source tab shows what a mail server would receive.</p>
                            <Fields rows={[
                                ['from', 'required', '"hello@acme.dev", "Acme <hello@acme.dev>" or {"email", "name"}'],
                                ['to', 'required', 'One address or a list of up to 50'],
                                ['cc, bcc', 'optional', 'Same format as to'],
                                ['reply_to', 'optional', 'One address'],
                                ['subject', 'optional', 'Up to 998 characters'],
                                ['html', 'one of html/text', 'The HTML body, up to 5 MB'],
                                ['text', 'one of html/text', 'The plain-text body'],
                                ['headers', 'optional', 'Extra headers, e.g. {"List-Unsubscribe": "<https://…>"}'],
                                ['attachments', 'optional', 'Up to 20 of {filename, content (base64), content_type, content_id}. Give content_id to use the file inline as src="cid:…"'],
                            ]} />
                            <CodeBlock samples={{
                                Request: `curl ${BASE}/send \\
  -H "Authorization: Bearer il_your_inbox_key" \\
  -H "Content-Type: application/json" \\
  -d '{"from":"Acme <hello@acme.dev>","to":"ada@example.com","subject":"Hi","html":"<p>Hello</p>"}'`,
                                'Response 201': `{
  "id": 318,
  "url": "https://…/inboxes/4/318"
}`,
                            }} />
                            <p>The checks run just after we reply, and take a few seconds when an email has many links.</p>
                        </Section>

                        <Section id="raw" title="Send a raw email" method="POST" path="/send/raw">
                            <p>
                                Already have the full email, headers and all? Post it as the request body
                                with <C>Content-Type: message/rfc822</C>. This is what the Laravel mail
                                driver in your inbox settings does, and what you’d get from
                                Nodemailer’s <C>buildMessage()</C> or Python’s <C>msg.as_string()</C>.
                                Up to 10 MB.
                            </p>
                            <CodeBlock samples={{ Request: `curl ${BASE}/send/raw \\
  -H "Authorization: Bearer il_your_inbox_key" \\
  -H "Content-Type: message/rfc822" \\
  --data-binary @welcome.eml` }} />
                        </Section>

                        <Section id="list" title="List emails" method="GET" path="/messages">
                            <p>Newest first. Handy in tests: send something, then fetch the latest email for that address.</p>
                            <Fields rows={[
                                ['to', 'optional', 'Only emails to this address (partial match)'],
                                ['subject', 'optional', 'Only subjects containing this text'],
                                ['limit', 'optional', '1 to 100, default 20'],
                            ]} />
                            <CodeBlock samples={{
                                Request: `curl "${BASE}/messages?to=ada@example.com&limit=1" \\
  -H "Authorization: Bearer il_your_inbox_key"`,
                                'Response 200': `{
  "data": [{
    "id": 318,
    "subject": "Reset your password",
    "from": { "email": "hello@acme.dev", "name": "Acme" },
    "to": [{ "email": "ada@example.com", "name": null }],
    "html": "…", "text": "…",
    "headers": { "Message-Id": "…", "Date": "…" },
    "spam_score": 0.7,
    "checked": true,
    "report": { … },
    "created_at": "2026-12-02T10:41:07+00:00"
  }]
}`,
                            }} />
                        </Section>

                        <Section id="get" title="Get one email" method="GET" path="/messages/{id}">
                            <p>Everything from the list, plus <C>raw</C>: the full source.</p>
                        </Section>

                        <Section id="clear" title="Empty the inbox" method="DELETE" path="/messages">
                            <p>Deletes every email in the inbox. Useful at the start of a test run. Returns <C>{'{"deleted": 12}'}</C>.</p>
                        </Section>

                        <Section id="report" title="The check report">
                            <p><C>report</C> is <C>null</C> until the checks finish (<C>checked: true</C>). Then it holds:</p>
                            <Fields rows={[
                                ['spam', '', '{score, threshold, findings: [{rule, points, title, fix}]}. Lower is better; 5 or more is likely spam'],
                                ['links', '', '[{url, text, status, code, note}]. status is ok, warn (redirect), broken, error or skipped'],
                                ['images', '', '[{src, alt, status, bytes, issues: [...]}]'],
                                ['support', '', 'Which of Apple Mail, Gmail, Outlook, Outlook.com and Yahoo support the HTML and CSS used, and whether Gmail will clip it'],
                                ['counts', '', '{broken_links, image_issues, support_issues}: quick numbers to assert on'],
                            ]} />
                        </Section>

                        <Section id="limits" title="Limits and errors">
                            <ul className="list-disc space-y-1 pl-5">
                                <li>120 requests a minute per inbox. Over that: <C>429</C>.</li>
                                <li>An inbox keeps up to 500 emails; the oldest are dropped first. Emails are deleted after the inbox’s retention period (1 to 30 days).</li>
                                <li><C>401</C>: missing or wrong key. 20 wrong keys in a minute from one address and you’ll get <C>429</C> for a minute.</li>
                                <li><C>422</C>: something in the request is wrong. The <C>errors</C> object says which field.</li>
                                <li>Link checks never call private or local network addresses, and don’t follow redirects.</li>
                            </ul>
                        </Section>
                    </main>
                </div>
                <SiteFooter />
            </div>
        </>
    );
}

function Section({ id, title, method, path, children }: { id: string; title: string; method?: string; path?: string; children: React.ReactNode }) {
    return (
        <section id={id} className="mt-14 scroll-mt-6">
            <h2 className="font-display text-2xl font-bold">{title}</h2>
            {method && (
                <p className="mt-2 font-mono text-sm">
                    <span className="mr-2 rounded bg-primary/10 px-1.5 py-0.5 font-semibold text-primary">{method}</span>
                    {path}
                </p>
            )}
            <div className="mt-4 grid gap-4 leading-relaxed text-foreground/85">{children}</div>
        </section>
    );
}

function C({ children }: { children: React.ReactNode }) {
    return <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-[0.88em]">{children}</code>;
}

function Fields({ rows }: { rows: [string, string, string][] }) {
    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-sm">
                <tbody className="divide-y">
                    {rows.map(([f, req, d]) => (
                        <tr key={f}>
                            <td className="p-3 align-top font-mono text-[13px] font-semibold whitespace-nowrap">{f}</td>
                            <td className="p-3 align-top text-xs whitespace-nowrap text-muted-foreground">{req}</td>
                            <td className="p-3 align-top">{d}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
