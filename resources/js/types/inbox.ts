export type Address = { email: string; name: string | null };

export type InboxSummary = {
    id: number;
    name: string;
    messages_count: number;
    unread_count: number;
    last_message_at: string | null;
    retention_days: number;
};

export type Inbox = {
    id: number;
    name: string;
    retention_days: number;
    max_messages: number;
    messages_count: number;
    key_hint: string;
};

export type MessageSummary = {
    id: number;
    subject: string;
    from: string | null;
    from_email: string | null;
    to: string;
    preview: string;
    spam_score: number | null;
    checked: boolean;
    unread: boolean;
    has_attachments: boolean;
    source: 'api' | 'raw' | 'sample';
    created_at: string;
};

export type LinkResult = {
    url: string;
    text: string;
    status: 'ok' | 'warn' | 'broken' | 'error' | 'skipped';
    code: number | null;
    note: string;
    bytes: number | null;
};

export type ImageResult = Omit<LinkResult, 'url' | 'text'> & {
    src: string;
    alt: string | null;
    issues: string[];
};

export type SpamFinding = {
    rule: string;
    points: number;
    title: string;
    fix: string;
};

export type Support = 'y' | 'p' | 'n';

export type Report = {
    spam: { score: number; threshold: number; findings: SpamFinding[] };
    links: LinkResult[];
    images: ImageResult[];
    support: {
        clients: Record<string, string>;
        features: { name: string; support: Record<string, Support>; fix: string; layout: boolean }[];
        works: Record<string, 'good' | 'check' | 'breaks'>;
        clipped: boolean;
        html_kb: number;
    } | null;
    counts: { broken_links: number; image_issues: number; support_issues: number };
};

export type Attachment = {
    id: number;
    filename: string;
    content_type: string;
    size: number;
    inline: boolean;
    url: string;
};

export type MessageDetail = MessageSummary & {
    from_name: string | null;
    to_list: Address[];
    cc: Address[];
    bcc: Address[];
    reply_to: string | null;
    text: string | null;
    has_html: boolean;
    headers: Record<string, string>;
    raw: string;
    size: number;
    report: Report | null;
    checked_at: string | null;
    preview_url: string;
    preview_dark_url: string;
    eml_url: string;
    attachments: Attachment[];
};
