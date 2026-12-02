import { cn } from '@/lib/utils';
import { risk } from '@/lib/format';

const TONE = {
    low: 'text-good',
    medium: 'text-warn',
    high: 'text-bad',
} as const;

const LABEL = { low: 'Low risk', medium: 'Some risk', high: 'Likely spam' } as const;

/** The spam score as a round postmark stamp. Lower is better; 5 or more is likely spam. */
export function Postmark({
    score,
    size = 'md',
    className,
}: {
    score: number | null;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}) {
    const r = risk(score);
    const dims = { sm: 'size-9 text-[11px]', md: 'size-16 text-base', lg: 'size-28 text-3xl' }[size];

    if (r === null) {
        return (
            <span
                className={cn('postmark shrink-0 animate-pulse text-muted-foreground', dims, className)}
                title="Checking…"
            >
                …
            </span>
        );
    }

    return (
        <span
            className={cn('postmark shrink-0 -rotate-6 font-bold', TONE[r], dims, className)}
            title={`Spam score ${score} (${LABEL[r]}). Lower is better; 5 or more is likely spam.`}
        >
            <span className="leading-none">{score?.toFixed(1)}</span>
            {size === 'lg' && (
                <span className="absolute bottom-4 font-sans text-[10px] font-semibold">
                    {LABEL[r]}
                </span>
            )}
        </span>
    );
}

export function riskLabel(score: number | null): string {
    const r = risk(score);
    return r ? LABEL[r] : 'Checking…';
}
