import { Link } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { Postmark } from '@/components/postmark';
import { when } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/inboxes';
import type { MessageSummary } from '@/types';

export function MessageList({
    inboxId,
    messages,
    activeId,
}: {
    inboxId: number;
    messages: MessageSummary[];
    activeId: number | null;
}) {
    return (
        <ul className="divide-y">
            {messages.map((m) => (
                <li key={m.id}>
                    <Link
                        href={show({ inbox: inboxId, message: m.id })}
                        preserveScroll
                        className={cn(
                            'flex gap-3 px-4 py-3 transition-colors hover:bg-muted/60',
                            activeId === m.id && 'bg-primary/[0.07] hover:bg-primary/10',
                        )}
                    >
                        <span className="mt-1.5 w-2 shrink-0">
                            {m.unread && (
                                <span className="block size-2 rounded-full bg-primary" title="New" />
                            )}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="flex items-baseline gap-2">
                                <span
                                    className={cn(
                                        'truncate text-sm',
                                        m.unread ? 'font-semibold' : 'font-medium',
                                    )}
                                >
                                    {m.from || 'No sender'}
                                </span>
                                <span className="ml-auto shrink-0 text-xs text-muted-foreground">
                                    {when(m.created_at)}
                                </span>
                            </span>
                            <span
                                className={cn(
                                    'block truncate text-sm',
                                    m.unread ? 'text-foreground' : 'text-foreground/80',
                                )}
                            >
                                {m.subject || '(no subject)'}
                            </span>
                            <span className="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                                {m.has_attachments && <Paperclip className="size-3 shrink-0" />}
                                <span className="truncate">To {m.to || 'nobody'}</span>
                            </span>
                        </span>
                        <Postmark score={m.checked ? m.spam_score : null} size="sm" className="mt-1 shrink-0" />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
