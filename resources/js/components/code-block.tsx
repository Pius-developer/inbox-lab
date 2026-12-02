import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';

/** Code with a copy button, and optional tabs for different languages. */
export function CodeBlock({ samples, className }: { samples: Record<string, string>; className?: string }) {
    const names = Object.keys(samples);
    const [active, setActive] = useState(names[0]);
    const [copied, copy] = useClipboard();
    const code = samples[active];

    return (
        <div className={cn('overflow-hidden rounded-xl border bg-[#17171a] text-[#ededef]', className)}>
            <div className="flex items-center gap-1 border-b border-white/10 px-2">
                {names.length > 1 &&
                    names.map((n) => (
                        <button
                            key={n}
                            type="button"
                            onClick={() => setActive(n)}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-xs font-medium',
                                n === active ? 'border-[#f2555a] text-white' : 'border-transparent text-white/55 hover:text-white',
                            )}
                        >
                            {n}
                        </button>
                    ))}
                <button
                    type="button"
                    onClick={() => copy(code)}
                    className="ml-auto flex items-center gap-1.5 rounded-md px-2 py-1.5 text-xs text-white/70 hover:bg-white/10 hover:text-white"
                >
                    {copied === code ? <Check className="size-3.5" /> : <Copy className="size-3.5" />}
                    {copied === code ? 'Copied' : 'Copy'}
                </button>
            </div>
            <pre className="overflow-x-auto p-4 font-mono text-[12.5px] leading-relaxed">{code}</pre>
        </div>
    );
}
