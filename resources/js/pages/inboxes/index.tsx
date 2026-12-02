import { Form, Head, Link } from '@inertiajs/react';
import { Inbox as InboxIcon, Plus } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { when } from '@/lib/format';
import { index, show, store } from '@/routes/inboxes';
import type { InboxSummary } from '@/types';

export default function Inboxes({ inboxes }: { inboxes: InboxSummary[] }) {
    return (
        <>
            <Head title="Inboxes" />
            <div className="mx-auto w-full max-w-4xl p-4 md:p-8">
                <div className="mb-8">
                    <h1 className="font-display text-3xl font-bold tracking-tight">
                        Your test inboxes
                    </h1>
                    <p className="mt-2 max-w-xl text-muted-foreground">
                        Point your app at an inbox instead of real people.
                        Every email it sends lands here, with a spam score,
                        link checks and a preview on desktop, tablet and phone.
                    </p>
                </div>

                <div className="grid gap-3">
                    {inboxes.map((inbox) => (
                        <Link
                            key={inbox.id}
                            href={show({ inbox: inbox.id })}
                            prefetch
                            className="group flex items-center gap-4 rounded-xl border bg-card p-4 transition-colors hover:border-primary/50"
                        >
                            <span className="grid size-11 place-items-center rounded-lg bg-primary/10 text-primary">
                                <InboxIcon className="size-5" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-semibold group-hover:text-primary">
                                    {inbox.name}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {inbox.messages_count}{' '}
                                    {inbox.messages_count === 1 ? 'email' : 'emails'}
                                    {' · last one '}
                                    {when(inbox.last_message_at)}
                                    {' · kept '}
                                    {inbox.retention_days}{' '}
                                    {inbox.retention_days === 1 ? 'day' : 'days'}
                                </span>
                            </span>
                            {inbox.unread_count > 0 && (
                                <span className="rounded-full bg-primary px-2.5 py-0.5 text-xs font-semibold text-primary-foreground">
                                    {inbox.unread_count} new
                                </span>
                            )}
                        </Link>
                    ))}
                </div>

                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="mt-6 rounded-xl border border-dashed p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="name" className="text-base font-semibold">
                                {inboxes.length === 0 ? 'Make your first inbox' : 'New inbox'}
                            </Label>
                            <p className="mt-1 text-sm text-muted-foreground">
                                One per app or environment works well, like
                                “Shop: staging” or “Mobile API: local”.
                            </p>
                            <div className="mt-3 flex flex-col gap-2 sm:flex-row">
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={60}
                                    placeholder="Shop: staging"
                                    className="sm:max-w-xs"
                                    autoFocus={inboxes.length === 0}
                                />
                                <Button type="submit" disabled={processing}>
                                    <Plus /> Create inbox
                                </Button>
                            </div>
                            <InputError message={errors.name} className="mt-2" />
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Inboxes.layout = {
    breadcrumbs: [{ title: 'Inboxes', href: index() }],
};
