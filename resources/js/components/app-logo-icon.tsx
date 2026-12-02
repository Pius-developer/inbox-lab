import type { SVGAttributes } from 'react';

/** An envelope with a postmark ring: Inbox Lab's mark. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 40 40"
            fill="none"
            stroke="currentColor"
            strokeWidth={3}
            strokeLinejoin="round"
            strokeLinecap="round"
            xmlns="http://www.w3.org/2000/svg"
        >
            <rect x="3" y="10" width="28" height="21" rx="3.5" />
            <path d="M4.5 12.5 17 21.5l12.5-9" />
            <circle cx="31" cy="11" r="6.5" fill="currentColor" strokeWidth={0} />
        </svg>
    );
}
