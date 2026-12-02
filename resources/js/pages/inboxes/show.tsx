import { Form, Head, Link, router } from '@inertiajs/react';
import { Code2, MailPlus, Settings, Trash2 } from 'lucide-react';
import { useEffect } from 'react';
import { MessageList } from '@/components/inbox/message-list';
import { MessageView } from '@/components/inbox/message-view';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { clear, index, sample, settings } from '@/routes/inboxes';
import type { Inbox, MessageDetail, MessageSummary } from '@/types';

type Props = {
    inbox: Inbox;
    messages: MessageSummary[];
    message: MessageDetail | null;
};

export default function ShowInbox({ inbox, messages, message }: Props) {
    // New emails appear on their own. While the open email is still being checked, refresh it too.
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.hidden) {
                return;
            }
            router.reload({
                only: message && !message.checked_at ? ['messages', 'inbox', 'message'] : ['messages', 'inbox'],
            });
        }, 4000);
        return () => window.clearInterval(timer);
    }, [message?.id, message?.checked_at]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <>
            <Head title={message ? `${message.subject || '(no subject)'} · ${inbox.name}` : inbox.name} />
            <div className="flex h-[calc(100svh-4rem)] min-h-0 flex-1 md:h-[calc(100svh-5rem)]">
                <aside
                    className={cn(
                        'flex w-full min-w-0 flex-col border-r lg:w-[340px] lg:shrink-0',
                        message && 'hidden lg:flex',
                    )}
                >
                    <div className="flex items-center gap-2 border-b px-4 py-3">
                        <div className="min-w-0 flex-1">
                            <h1 className="truncate font-display text-lg font-bold">{inbox.name}</h1>
                            <p className="text-xs text-muted-foreground">
                                {inbox.messages_count} {inbox.messages_count === 1 ? 'email' : 'emails'} · live
                                <span className="ml-1.5 inline-block size-1.5 animate-pulse rounded-full bg-good align-middle" />
                            </p>
                        </div>
                        <Button variant="ghost" size="icon" asChild title="API key and settings">
                            <Link href={settings(inbox.id)}><Settings /></Link>
                        </Button>
                    </div>
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {messages.length === 0 ? (
                            <Empty inboxId={inbox.id} />
                        ) : (
                            <MessageList inboxId={inbox.id} messages={messages} activeId={message?.id ?? null} />
                        )}
                    </div>
                    <div className="flex gap-1 border-t p-2">
                        <Form {...sample.form(inbox.id)} className="flex-1">
                            {({ processing }) => (
                                <Button variant="ghost" size="sm" className="w-full justify-start" disabled={processing}>
                                    <MailPlus /> Send a sample email
                                </Button>
                            )}
                        </Form>
                        {messages.length > 0 && (
                            <Form {...clear.form(inbox.id)} onBefore={() => confirm(`Delete all ${messages.length} emails in “${inbox.name}”?`)}>
                                <Button variant="ghost" size="sm" title="Empty this inbox" className="hover:text-bad">
                                    <Trash2 />
                                </Button>
                            </Form>
                        )}
                    </div>
                </aside>

                <section className={cn('min-w-0 flex-1 flex-col', message ? 'flex' : 'hidden lg:flex')}>
                    {message ? (
                        <MessageView key={message.id} inboxId={inbox.id} message={message} />
                    ) : (
                        <div className="grid flex-1 place-items-center p-8 text-center">
                            <div className="max-w-sm">
                                <p className="font-display text-xl font-bold">Pick an email</p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Or send one from your app. The API key and copy-paste code are in{' '}
                                    <Link href={settings(inbox.id)} className="text-primary underline-offset-4 hover:underline">settings</Link>.
                                </p>
                            </div>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

function Empty({ inboxId }: { inboxId: number }) {
    return (
        <div className="p-6 text-sm">
            <p className="font-display text-lg font-bold">Nothing here yet</p>
            <p className="mt-1 text-muted-foreground">
                Send your first email with the API key, or try a sample to see what the checks find.
            </p>
            <Button asChild variant="outline" size="sm" className="mt-4">
                <Link href={settings(inboxId)}><Code2 /> Get the API key and code</Link>
            </Button>
        </div>
    );
}

ShowInbox.layout = {
    breadcrumbs: [{ title: 'Inboxes', href: index() }],
};
