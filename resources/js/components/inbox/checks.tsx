import { CircleAlert, CircleCheck, CircleMinus, CircleX, ExternalLink, TriangleAlert } from 'lucide-react';
import { Postmark, riskLabel } from '@/components/postmark';
import { bytes } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { LinkResult, Report, Support } from '@/types';

const STATUS = {
    ok: { icon: CircleCheck, cls: 'text-good', label: 'Works' },
    warn: { icon: TriangleAlert, cls: 'text-warn', label: 'Check' },
    broken: { icon: CircleX, cls: 'text-bad', label: 'Broken' },
    error: { icon: CircleX, cls: 'text-bad', label: 'Failed' },
    skipped: { icon: CircleMinus, cls: 'text-muted-foreground', label: 'Skipped' },
} as const;

export function StatusIcon({ status }: { status: LinkResult['status'] }) {
    const s = STATUS[status];
    const Icon = s.icon;
    return <Icon className={cn('size-4 shrink-0', s.cls)} aria-label={s.label} />;
}

/** The four results at the top of an email: spam, links, images, email apps. */
export function CheckSummary({ report, onOpen }: { report: Report | null; onOpen: (section: string) => void }) {
    if (!report) {
        return (
            <div className="flex items-center gap-3 rounded-xl border border-dashed px-4 py-3 text-sm text-muted-foreground">
                <Postmark score={null} size="sm" /> Checking links, images and spam rules…
            </div>
        );
    }
    const links = report.links.filter((l) => l.status !== 'skipped');
    const works = report.support ? Object.entries(report.support.works) : [];
    const breaking = works.filter(([, w]) => w === 'breaks').map(([c]) => report.support!.clients[c]);
    const checking = works.filter(([, w]) => w === 'check').map(([c]) => report.support!.clients[c]);

    const tile = 'flex items-center gap-2.5 rounded-xl border bg-card px-3 py-2.5 text-left transition-colors hover:border-primary/40 sm:gap-3 sm:px-4 sm:py-3';
    return (
        <div className="grid grid-cols-2 gap-2 xl:grid-cols-4">
            <button type="button" className={tile} onClick={() => onOpen('spam')}>
                <Postmark score={report.spam.score} size="sm" />
                <span>
                    <span className="block text-sm font-semibold">{riskLabel(report.spam.score)}</span>
                    <span className="block text-xs text-muted-foreground">
                        Spam score {report.spam.score} of {report.spam.threshold}
                    </span>
                </span>
            </button>
            <button type="button" className={tile} onClick={() => onOpen('links')}>
                <Count n={report.counts.broken_links} />
                <span>
                    <span className="block text-sm font-semibold">
                        {report.counts.broken_links > 0
                            ? `${report.counts.broken_links} broken ${report.counts.broken_links === 1 ? 'link' : 'links'}`
                            : links.length > 0 ? 'All links work' : 'No links'}
                    </span>
                    <span className="block text-xs text-muted-foreground">{links.length} checked</span>
                </span>
            </button>
            <button type="button" className={tile} onClick={() => onOpen('images')}>
                <Count n={report.counts.image_issues} warn />
                <span>
                    <span className="block text-sm font-semibold">
                        {report.counts.image_issues > 0
                            ? `${report.counts.image_issues} ${report.counts.image_issues === 1 ? 'image needs' : 'images need'} work`
                            : report.images.length > 0 ? 'Images look fine' : 'No images'}
                    </span>
                    <span className="block text-xs text-muted-foreground">{report.images.length} found</span>
                </span>
            </button>
            <button type="button" className={tile} onClick={() => onOpen('support')}>
                <Count n={breaking.length || checking.length} warn={breaking.length === 0} />
                <span className="min-w-0">
                    <span className="block text-sm font-semibold">
                        {!report.support
                            ? 'Plain text only'
                            : breaking.length
                              ? `Layout breaks in ${breaking.length} ${breaking.length === 1 ? 'app' : 'apps'}`
                              : checking.length
                                ? 'Small differences'
                                : 'Fine in all 5 apps'}
                    </span>
                    <span className="block truncate text-xs text-muted-foreground">
                        {breaking.length ? breaking.join(', ') : checking.length ? checking.join(', ') : 'Apple Mail, Gmail, Outlook, Yahoo'}
                    </span>
                </span>
            </button>
        </div>
    );
}

function Count({ n, warn = false }: { n: number; warn?: boolean }) {
    return (
        <span
            className={cn(
                'grid size-9 shrink-0 place-items-center rounded-full text-sm font-bold',
                n === 0 ? 'bg-good/10 text-good' : warn ? 'bg-warn/10 text-warn' : 'bg-bad/10 text-bad',
            )}
        >
            {n === 0 ? <CircleCheck className="size-4" /> : n}
        </span>
    );
}

const SUPPORT: Record<Support, { label: string; cls: string }> = {
    y: { label: 'Yes', cls: 'bg-good/10 text-good' },
    p: { label: 'Partly', cls: 'bg-warn/10 text-warn' },
    n: { label: 'No', cls: 'bg-bad/10 text-bad' },
};

/** Every finding in full. */
export function CheckDetails({ report }: { report: Report }) {
    return (
        <div className="grid gap-10">
            <section id="check-spam">
                <div className="flex items-center gap-5">
                    <Postmark score={report.spam.score} size="lg" />
                    <div>
                        <h3 className="font-display text-xl font-bold">{riskLabel(report.spam.score)}</h3>
                        <p className="mt-1 max-w-lg text-sm text-muted-foreground">
                            Each problem adds points, like spam filters do. Under 2.5 is good; 5 or more
                            usually lands in spam. This checks the content only: your sending domain’s
                            SPF, DKIM and DMARC matter too.
                        </p>
                    </div>
                </div>
                {report.spam.findings.length === 0 ? (
                    <p className="mt-4 flex items-center gap-2 text-sm text-good">
                        <CircleCheck className="size-4" /> Nothing in this email raised the score.
                    </p>
                ) : (
                    <ul className="mt-5 divide-y rounded-xl border">
                        {report.spam.findings.map((f) => (
                            <li key={f.rule} className="flex gap-4 p-4">
                                <span className="w-12 shrink-0 text-right font-display font-bold text-bad">+{f.points}</span>
                                <span>
                                    <span className="block text-sm font-semibold">{f.title}</span>
                                    <span className="block text-sm text-muted-foreground">{f.fix}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section id="check-links">
                <h3 className="font-display text-xl font-bold">Links</h3>
                <p className="mt-1 text-sm text-muted-foreground">
                    We opened every link once, without following redirects. Links to localhost or a
                    private network are flagged: your readers can’t open them.
                </p>
                {report.links.length === 0 ? (
                    <p className="mt-4 text-sm text-muted-foreground">This email has no links.</p>
                ) : (
                    <ul className="mt-4 divide-y rounded-xl border">
                        {report.links.map((l, i) => (
                            <li key={i} className="flex items-start gap-3 p-3">
                                <StatusIcon status={l.status} />
                                <span className="min-w-0 flex-1">
                                    <a href={l.url} target="_blank" rel="noreferrer noopener" className="flex items-center gap-1 text-sm font-medium break-all hover:text-primary">
                                        {l.url} <ExternalLink className="size-3 shrink-0" />
                                    </a>
                                    <span className="block text-xs text-muted-foreground">
                                        {l.text ? `“${l.text}” · ` : ''}
                                        {l.code ? `${l.code} · ` : ''}
                                        {l.note}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section id="check-images">
                <h3 className="font-display text-xl font-bold">Images</h3>
                {report.images.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">This email has no images.</p>
                ) : (
                    <ul className="mt-4 divide-y rounded-xl border">
                        {report.images.map((img, i) => (
                            <li key={i} className="flex items-start gap-3 p-3">
                                <StatusIcon status={img.status === 'ok' && img.issues.length ? 'warn' : img.status} />
                                <span className="min-w-0 flex-1 text-sm">
                                    <span className="block font-medium break-all">{img.src.startsWith('data:') ? 'Embedded image (data: URI)' : img.src}</span>
                                    <span className="block text-xs text-muted-foreground">
                                        {img.alt !== null ? `Alt text: “${img.alt}”` : 'No alt text'}
                                        {img.bytes ? ` · ${bytes(img.bytes)}` : ''}
                                        {` · ${img.note}`}
                                    </span>
                                    {img.issues.length > 0 && (
                                        <span className="mt-1 flex flex-wrap gap-1.5">
                                            {img.issues.map((x) => (
                                                <span key={x} className="rounded-md bg-warn/10 px-2 py-0.5 text-xs text-warn">{x}</span>
                                            ))}
                                        </span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section id="check-support">
                <h3 className="font-display text-xl font-bold">Email app support</h3>
                {!report.support ? (
                    <p className="mt-2 text-sm text-muted-foreground">Plain-text email: it looks the same everywhere.</p>
                ) : (
                    <>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            HTML and CSS this email uses that some apps don’t support. Based on public
                            support tables (caniemail.com), so treat it as a guide and test big sends in
                            the real apps.
                        </p>
                        {report.support.clipped && (
                            <p className="mt-4 flex gap-2 rounded-xl bg-warn/10 p-3 text-sm text-warn">
                                <CircleAlert className="mt-0.5 size-4 shrink-0" />
                                The HTML is {report.support.html_kb} KB. Gmail cuts emails over about 102 KB and
                                hides the rest behind “View entire message”, including your footer and unsubscribe link.
                            </p>
                        )}
                        {report.support.features.length === 0 ? (
                            <p className="mt-4 flex items-center gap-2 text-sm text-good">
                                <CircleCheck className="size-4" /> Nothing here causes trouble in the five big apps.
                            </p>
                        ) : (
                            <div className="mt-4 overflow-x-auto rounded-xl border">
                                <table className="w-full min-w-[640px] text-sm">
                                    <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="p-3 font-medium">Feature</th>
                                            {Object.values(report.support.clients).map((c) => (
                                                <th key={c} className="p-3 text-center font-medium">{c}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {report.support.features.map((f) => (
                                            <tr key={f.name}>
                                                <td className="p-3 align-top">
                                                    <span className="block font-medium">{f.name}</span>
                                                    {f.fix && <span className="block text-xs text-muted-foreground">{f.fix}</span>}
                                                </td>
                                                {Object.keys(report.support!.clients).map((c) => (
                                                    <td key={c} className="p-3 text-center align-top">
                                                        <span className={cn('inline-block rounded-md px-2 py-0.5 text-xs font-medium', SUPPORT[f.support[c]].cls)}>
                                                            {SUPPORT[f.support[c]].label}
                                                        </span>
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </>
                )}
            </section>
        </div>
    );
}
