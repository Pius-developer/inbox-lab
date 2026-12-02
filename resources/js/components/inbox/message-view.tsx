import { Form, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Monitor, Moon, Paperclip, RefreshCw, Smartphone, Sun, Tablet, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CheckDetails, CheckSummary } from '@/components/inbox/checks';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { bytes } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/inboxes';
import { destroy, recheck } from '@/routes/messages';
import type { Address, MessageDetail } from '@/types';

type Tab = 'preview' | 'text' | 'source' | 'headers' | 'checks' | 'attachments';
const WIDTHS = { desktop: '100%', tablet: '768px', phone: '375px' } as const;

function people(list: Address[]): string {
    return list.map((a) => (a.name ? `${a.name} <${a.email}>` : a.email)).join(', ');
}

export function MessageView({ inboxId, message }: { inboxId: number; message: MessageDetail }) {
    const [tab, setTab] = useState<Tab>(message.has_html ? 'preview' : 'text');
    const [device, setDevice] = useState<keyof typeof WIDTHS>('desktop');
    const [dark, setDark] = useState(false);
    const files = message.attachments.filter((a) => !a.inline);

    const open = (section: string) => {
        setTab('checks');
        requestAnimationFrame(() => document.getElementById(`check-${section}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    };

    const tabs: [Tab, string][] = [
        ...(message.has_html ? ([['preview', 'Preview']] as [Tab, string][]) : []),
        ['text', 'Plain text'],
        ['checks', 'Checks'],
        ['source', 'Source'],
        ['headers', 'Headers'],
        ...(message.attachments.length ? ([['attachments', `Attachments (${message.attachments.length})`]] as [Tab, string][]) : []),
    ];

    return (
        <article className="flex min-h-0 flex-1 flex-col">
            <header className="border-b p-4 md:px-6">
                <Link href={show({ inbox: inboxId })} className="mb-3 inline-flex items-center gap-1 text-sm text-muted-foreground lg:hidden">
                    <ArrowLeft className="size-4" /> All emails
                </Link>
                <div className="flex flex-wrap items-start gap-3">
                    <h2 className="min-w-0 flex-1 font-display text-2xl leading-tight font-bold break-words">
                        {message.subject || '(no subject)'}
                    </h2>
                    <div className="flex gap-1">
                        <Form {...recheck.form(message.id)} options={{ preserveScroll: true }}>
                            {({ processing }) => (
                                <Button variant="ghost" size="icon" type="submit" disabled={processing} title="Run the checks again">
                                    <RefreshCw className={cn(processing && 'animate-spin')} />
                                </Button>
                            )}
                        </Form>
                        <Button variant="ghost" size="icon" asChild title="Download as .eml">
                            <a href={message.eml_url}><Download /></a>
                        </Button>
                        <Form {...destroy.form(message.id)} onBefore={() => confirm('Delete this email?')}>
                            <Button variant="ghost" size="icon" type="submit" title="Delete" className="hover:text-bad">
                                <Trash2 />
                            </Button>
                        </Form>
                    </div>
                </div>
                <dl className="mt-3 grid grid-cols-[4.5rem_1fr] gap-x-3 gap-y-1 text-sm">
                    <dt className="text-muted-foreground">From</dt>
                    <dd className="break-all">
                        {message.from_name ? <><b className="font-medium">{message.from_name}</b> &lt;{message.from_email}&gt;</> : message.from_email}
                    </dd>
                    <dt className="text-muted-foreground">To</dt>
                    <dd className="break-all">{people(message.to_list) || '—'}</dd>
                    {message.cc.length > 0 && (<><dt className="text-muted-foreground">Cc</dt><dd className="break-all">{people(message.cc)}</dd></>)}
                    {message.bcc.length > 0 && (<><dt className="text-muted-foreground">Bcc</dt><dd className="break-all">{people(message.bcc)}</dd></>)}
                    {message.reply_to && (<><dt className="text-muted-foreground">Reply to</dt><dd className="break-all">{message.reply_to}</dd></>)}
                    <dt className="text-muted-foreground">Received</dt>
                    <dd>
                        {new Date(message.created_at).toLocaleString()} · {bytes(message.size)}
                        {message.source === 'sample' && <span className="ml-2 rounded bg-muted px-1.5 py-0.5 text-xs">Sample</span>}
                    </dd>
                </dl>
                <div className="mt-4">
                    <CheckSummary report={message.report} onOpen={open} />
                </div>
            </header>

            <nav className="flex gap-1 overflow-x-auto border-b px-2 md:px-4" aria-label="Email views">
                {tabs.map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setTab(key)}
                        className={cn(
                            '-mb-px border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap transition-colors',
                            tab === key ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {label}
                    </button>
                ))}
            </nav>

            <div className="min-h-0 flex-1 overflow-y-auto">
                {tab === 'preview' && (
                    <div className="flex h-full min-h-[560px] flex-col">
                        <div className="flex flex-wrap items-center gap-3 border-b bg-muted/30 px-4 py-2">
                            <ToggleGroup type="single" value={device} onValueChange={(v) => v && setDevice(v as keyof typeof WIDTHS)} size="sm" variant="outline">
                                <ToggleGroupItem value="desktop" aria-label="Desktop width"><Monitor /> <span className="hidden sm:inline">Desktop</span></ToggleGroupItem>
                                <ToggleGroupItem value="tablet" aria-label="Tablet width"><Tablet /> <span className="hidden sm:inline">Tablet</span></ToggleGroupItem>
                                <ToggleGroupItem value="phone" aria-label="Phone width"><Smartphone /> <span className="hidden sm:inline">Phone</span></ToggleGroupItem>
                            </ToggleGroup>
                            <ToggleGroup type="single" value={dark ? 'dark' : 'light'} onValueChange={(v) => v && setDark(v === 'dark')} size="sm" variant="outline">
                                <ToggleGroupItem value="light" aria-label="Light mode"><Sun /></ToggleGroupItem>
                                <ToggleGroupItem value="dark" aria-label="Dark mode, as apps that force it"><Moon /></ToggleGroupItem>
                            </ToggleGroup>
                            {dark && <span className="text-xs text-muted-foreground">Simulates apps that force dark mode by inverting colours.</span>}
                        </div>
                        <div className="flex flex-1 justify-center overflow-auto bg-muted/40 p-3 md:p-6">
                            <iframe
                                key={`${message.id}-${dark}`}
                                src={dark ? message.preview_dark_url : message.preview_url}
                                title="Email preview"
                                sandbox="allow-popups allow-popups-to-escape-sandbox"
                                referrerPolicy="no-referrer"
                                className={cn(
                                    'h-full min-h-[520px] rounded-lg border bg-white shadow-sm transition-[width] duration-300',
                                    device === 'phone' && 'rounded-[28px] border-[6px] border-foreground/80',
                                )}
                                style={{ width: WIDTHS[device], maxWidth: '100%' }}
                            />
                        </div>
                    </div>
                )}

                {tab === 'text' && (
                    <div className="p-4 md:p-6">
                        {message.text ? (
                            <pre className="font-mono text-sm leading-relaxed whitespace-pre-wrap">{message.text}</pre>
                        ) : (
                            <p className="max-w-lg text-sm text-muted-foreground">
                                This email has no plain-text version. Some people read email as text only, and
                                spam filters expect one, so it’s worth adding.
                            </p>
                        )}
                    </div>
                )}

                {tab === 'checks' && (
                    <div className="p-4 md:p-6">
                        {message.report ? <CheckDetails report={message.report} /> : <p className="text-sm text-muted-foreground">Still checking…</p>}
                    </div>
                )}

                {tab === 'source' && (
                    <pre className="p-4 font-mono text-xs leading-relaxed break-all whitespace-pre-wrap md:p-6">{message.raw}</pre>
                )}

                {tab === 'headers' && (
                    <dl className="divide-y text-sm">
                        {Object.entries(message.headers).map(([k, v]) => (
                            <div key={k} className="grid gap-1 px-4 py-2.5 md:grid-cols-[14rem_1fr] md:px-6">
                                <dt className="font-medium">{k}</dt>
                                <dd className="font-mono text-xs break-all whitespace-pre-wrap text-muted-foreground">{v}</dd>
                            </div>
                        ))}
                    </dl>
                )}

                {tab === 'attachments' && (
                    <ul className="grid gap-2 p-4 md:p-6">
                        {message.attachments.map((a) => (
                            <li key={a.id}>
                                <a href={a.url} target="_blank" rel="noreferrer" className="flex items-center gap-3 rounded-xl border p-3 hover:border-primary/40">
                                    <Paperclip className="size-4 text-muted-foreground" />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-medium">{a.filename}</span>
                                        <span className="block text-xs text-muted-foreground">
                                            {a.content_type} · {bytes(a.size)}{a.inline ? ' · shown inside the email' : ''}
                                        </span>
                                    </span>
                                </a>
                            </li>
                        ))}
                        {files.length === 0 && message.attachments.length > 0 && (
                            <li className="text-xs text-muted-foreground">All attachments are images shown inside the email.</li>
                        )}
                    </ul>
                )}
            </div>
        </article>
    );
}
