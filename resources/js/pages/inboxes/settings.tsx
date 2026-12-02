import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, Eye, EyeOff, KeyRound } from 'lucide-react';
import { useState } from 'react';
import { CodeBlock } from '@/components/code-block';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { snippets } from '@/lib/snippets';
import { docs } from '@/routes';
import { destroy, index, rotate, show, update } from '@/routes/inboxes';
import type { Inbox } from '@/types';

type Props = {
    inbox: Inbox & { token: string; retention_choices: number[] };
    endpoint: string;
};

export default function InboxSettings({ inbox, endpoint }: Props) {
    const [reveal, setReveal] = useState(false);
    const [copied, copy] = useClipboard();

    return (
        <>
            <Head title={`${inbox.name} settings`} />
            <div className="mx-auto w-full max-w-3xl p-4 md:p-8">
                <Link href={show({ inbox: inbox.id })} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" /> Back to {inbox.name}
                </Link>
                <h1 className="mt-3 font-display text-3xl font-bold tracking-tight">Send emails to this inbox</h1>
                <p className="mt-2 text-muted-foreground">
                    Use the API key below wherever your app sends email, on local and staging only.
                    Emails go to this inbox instead of reaching anyone.
                </p>

                <section className="mt-8 rounded-xl border p-5">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <KeyRound className="size-4 text-primary" /> API key
                    </h2>
                    <div className="mt-3 flex flex-col gap-2 sm:flex-row">
                        <code className="flex-1 truncate rounded-lg border bg-muted/40 px-3 py-2 font-mono text-sm">
                            {reveal ? inbox.token : inbox.key_hint}
                        </code>
                        <div className="flex gap-2">
                            <Button variant="outline" onClick={() => setReveal(!reveal)}>
                                {reveal ? <EyeOff /> : <Eye />} {reveal ? 'Hide' : 'Show'}
                            </Button>
                            <Button variant="outline" onClick={() => copy(inbox.token)}>
                                {copied === inbox.token ? <Check /> : <Copy />} {copied === inbox.token ? 'Copied' : 'Copy'}
                            </Button>
                        </div>
                    </div>
                    <p className="mt-3 text-sm text-muted-foreground">
                        Treat it like a password. If it leaks, make a new one: the old key stops working at once.
                    </p>
                    <Form {...rotate.form(inbox.id)} onBefore={() => confirm('Make a new key? Apps using the old one will stop sending here.')} className="mt-3">
                        {({ processing }) => (
                            <Button variant="secondary" size="sm" disabled={processing}>Make a new key</Button>
                        )}
                    </Form>
                </section>

                <section className="mt-8">
                    <h2 className="font-display text-xl font-bold">Copy-paste code</h2>
                    <p className="mt-1 mb-3 text-sm text-muted-foreground">
                        Your key is already in it. Full details are in the{' '}
                        <Link href={docs()} className="text-primary underline-offset-4 hover:underline">API docs</Link>,
                        including how to read emails back in automated tests.
                    </p>
                    <CodeBlock samples={snippets(endpoint, reveal ? inbox.token : 'YOUR_API_KEY')} />
                    {!reveal && (
                        <p className="mt-2 text-xs text-muted-foreground">
                            Showing a placeholder. Press “Show” above to fill in your real key.
                        </p>
                    )}
                </section>

                <Form {...update.form(inbox.id)} options={{ preserveScroll: true }} className="mt-10 rounded-xl border p-5">
                    {({ processing, errors }) => (
                        <>
                            <h2 className="font-semibold">Inbox</h2>
                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input id="name" name="name" defaultValue={inbox.name} required maxLength={60} />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="retention_days">Keep emails for</Label>
                                    <select
                                        id="retention_days"
                                        name="retention_days"
                                        defaultValue={inbox.retention_days}
                                        className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                    >
                                        {inbox.retention_choices.map((d) => (
                                            <option key={d} value={d}>{d} {d === 1 ? 'day' : 'days'}</option>
                                        ))}
                                    </select>
                                    <InputError message={errors.retention_days} />
                                </div>
                            </div>
                            <p className="mt-3 text-sm text-muted-foreground">
                                Older emails are deleted automatically. An inbox holds up to {inbox.max_messages} emails; past that, the oldest go first.
                            </p>
                            <Button className="mt-4" disabled={processing}>Save</Button>
                        </>
                    )}
                </Form>

                <section className="mt-8 rounded-xl border border-bad/30 p-5">
                    <h2 className="font-semibold text-bad">Delete this inbox</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Deletes the inbox, its {inbox.messages_count} {inbox.messages_count === 1 ? 'email' : 'emails'} and its API key. This can’t be undone.
                    </p>
                    <Form {...destroy.form(inbox.id)} onBefore={() => confirm(`Delete “${inbox.name}” and all its emails?`)} className="mt-3">
                        <Button variant="destructive" size="sm">Delete inbox</Button>
                    </Form>
                </section>
            </div>
        </>
    );
}

InboxSettings.layout = {
    breadcrumbs: [{ title: 'Inboxes', href: index() }],
};
