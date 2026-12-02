import { Head, Link, usePage } from '@inertiajs/react';
import { CircleX, Link2, MonitorSmartphone, ShieldAlert, TriangleAlert } from 'lucide-react';
import { CodeBlock } from '@/components/code-block';
import { SiteFooter, SiteHeader } from '@/components/site-chrome';
import { docs, register } from '@/routes';
import { index as inboxes } from '@/routes/inboxes';

const ENV = `MAIL_MAILER=inboxlab
INBOXLAB_KEY=il_your_inbox_key`;

const TEST = `it('emails a reset link', function () {
    $this->post('/forgot-password', ['email' => 'ada@example.com']);

    $mail = Http::withToken(env('INBOXLAB_KEY'))
        ->get('https://inboxlab.ejikepius.dev/api/v1/messages', ['to' => 'ada@example.com'])
        ->json('data.0');

    expect($mail['subject'])->toBe('Reset your password')
        ->and($mail['report']['counts']['broken_links'])->toBe(0);
});`;

export default function Welcome() {
    const { auth } = usePage().props;
    const start = auth.user ? inboxes() : register();

    return (
        <>
            <Head title="Test your app’s emails before your users see them" />
            <div className="min-h-screen bg-background">
                <SiteHeader />

                <main>
                    <section className="mx-auto grid max-w-6xl items-center gap-12 px-5 pt-10 pb-20 lg:grid-cols-[1.05fr_1fr] lg:pt-16 [&>*]:min-w-0">
                        <div>
                            <h1 className="font-display text-[2.6rem] leading-[1.05] font-bold tracking-tight sm:text-6xl">
                                See every email your app sends, before your users do.
                            </h1>
                            <p className="mt-6 max-w-xl text-lg text-muted-foreground">
                                Point your app at a private test inbox instead of real people. Every
                                email lands there and gets checked: links that go nowhere, words that
                                trip spam filters, images with no alt text, and layouts that fall
                                apart in Outlook.
                            </p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                <Link href={start} className="rounded-full bg-primary px-6 py-3 font-semibold text-primary-foreground shadow-sm hover:bg-primary/90">
                                    {auth.user ? 'Open your inboxes' : 'Create a free inbox'}
                                </Link>
                                <Link href={docs()} className="rounded-full border px-6 py-3 font-semibold hover:bg-muted">
                                    Read the API docs
                                </Link>
                            </div>
                            <p className="mt-4 text-sm text-muted-foreground">
                                Works with Laravel, Node, Python, plain PHP, or anything that can send an HTTP request.
                            </p>
                        </div>
                        <HeroMock />
                    </section>

                    <section className="border-y bg-muted/40">
                        <div className="mx-auto grid max-w-6xl gap-10 px-5 py-20 md:grid-cols-3">
                            <Feature icon={ShieldAlert} title="A spam score with reasons">
                                Rules like the ones spam filters use: shouting subject lines, link
                                shorteners, link text that names one site and goes to another, no
                                plain-text part. Each one comes with the fix.
                            </Feature>
                            <Feature icon={Link2} title="Every link and image opened">
                                Finds the link to localhost:8000 you forgot to change, the 404 banner
                                image and the redirect chain. Private network addresses are never
                                fetched.
                            </Feature>
                            <Feature icon={MonitorSmartphone} title="Desktop, tablet, phone, dark">
                                Preview at three widths and in forced dark mode, and see which of
                                Apple Mail, Gmail, Outlook, Outlook.com and Yahoo will break your
                                layout, and why.
                            </Feature>
                        </div>
                    </section>

                    <section className="mx-auto grid max-w-6xl items-center gap-10 px-5 py-20 lg:grid-cols-2 [&>*]:min-w-0">
                        <div>
                            <h2 className="font-display text-3xl font-bold tracking-tight sm:text-4xl">
                                Two lines in your staging <code className="font-mono text-[0.8em]">.env</code>.
                            </h2>
                            <p className="mt-4 max-w-lg text-muted-foreground">
                                Laravel apps add a small mail driver and switch to it; everything else
                                posts JSON or the raw email to one endpoint. Your production settings
                                stay exactly as they are.
                            </p>
                        </div>
                        <CodeBlock samples={{ '.env': ENV }} />
                    </section>

                    <section className="mx-auto grid max-w-6xl items-center gap-10 px-5 pb-24 lg:grid-cols-2 [&>*]:min-w-0">
                        <CodeBlock samples={{ 'Pest test': TEST }} className="lg:order-1" />
                        <div className="lg:order-2">
                            <h2 className="font-display text-3xl font-bold tracking-tight sm:text-4xl">
                                Your tests can read the inbox too.
                            </h2>
                            <p className="mt-4 max-w-lg text-muted-foreground">
                                Fetch the latest email for an address, check its subject, pull the
                                reset code out of the text, and fail the build if a link is broken.
                                The same API powers the inbox you see.
                            </p>
                        </div>
                    </section>
                </main>

                <SiteFooter />
            </div>
        </>
    );
}

function Feature({ icon: Icon, title, children }: { icon: typeof Link2; title: string; children: React.ReactNode }) {
    return (
        <div>
            <Icon className="size-6 text-primary" />
            <h3 className="mt-4 font-display text-xl font-bold">{title}</h3>
            <p className="mt-2 text-muted-foreground">{children}</p>
        </div>
    );
}

/** A still of the product: one email, opened, with its postmark and findings. */
function HeroMock() {
    return (
        <div className="relative">
            <div className="rounded-2xl border bg-card p-5 shadow-[0_24px_60px_-30px_rgba(22,22,26,0.35)] sm:p-6">
                <div className="flex items-start gap-4">
                    <div className="min-w-0 flex-1">
                        <p className="text-xs text-muted-foreground">Shop: staging · just now</p>
                        <p className="mt-1 font-display text-xl font-bold">Order #1042 has shipped</p>
                        <p className="mt-1 truncate text-sm text-muted-foreground">
                            Kettle &amp; Crumb &lt;orders@kettleandcrumb.example&gt; → amara@example.com
                        </p>
                    </div>
                    <span className="postmark size-24 shrink-0 -rotate-12 text-2xl font-bold text-warn">
                        <span className="leading-none">2.4</span>
                        <span className="absolute bottom-3.5 font-sans text-[9px] font-semibold">Some risk</span>
                    </span>
                </div>
                <ul className="mt-5 grid gap-2 text-sm">
                    <MockRow icon={<CircleX className="size-4 text-bad" />} title="Broken link" note="“Track your parcel” goes to http://localhost:8000" />
                    <MockRow icon={<CircleX className="size-4 text-bad" />} title="Image not found (404)" note="example.com/img/brew-guide-banner.jpg" />
                    <MockRow icon={<TriangleAlert className="size-4 text-warn" />} title="Breaks in Outlook (Windows)" note="display: flex and border-radius aren’t supported" />
                    <MockRow icon={<TriangleAlert className="size-4 text-warn" />} title="1 image has no alt text" note="Shown as an empty box when images are off" />
                </ul>
                <div className="mt-5 flex gap-2 text-xs">
                    {['Desktop', 'Tablet', 'Phone', 'Dark'].map((d, i) => (
                        <span key={d} className={i === 2 ? 'rounded-md bg-foreground px-2.5 py-1 text-background' : 'rounded-md border px-2.5 py-1 text-muted-foreground'}>
                            {d}
                        </span>
                    ))}
                </div>
            </div>
        </div>
    );
}

function MockRow({ icon, title, note }: { icon: React.ReactNode; title: string; note: string }) {
    return (
        <li className="flex gap-3 rounded-lg border px-3 py-2.5">
            <span className="mt-0.5">{icon}</span>
            <span className="min-w-0">
                <span className="block font-medium">{title}</span>
                <span className="block truncate text-xs text-muted-foreground">{note}</span>
            </span>
        </li>
    );
}
