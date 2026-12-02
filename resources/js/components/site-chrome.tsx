import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { docs, home, login, register } from '@/routes';
import { index as inboxes } from '@/routes/inboxes';

/** Header and footer for the public pages (landing and API docs). */
export function SiteHeader() {
    const { auth } = usePage().props;

    return (
        <header className="mx-auto flex w-full max-w-6xl items-center gap-6 px-5 py-5">
            <Link href={home()} className="flex items-center gap-2">
                <span className="grid size-8 place-items-center rounded-lg bg-primary">
                    <AppLogoIcon className="size-5 text-white" />
                </span>
                <span className="font-display text-lg font-bold">Inbox Lab</span>
            </Link>
            <nav className="ml-auto flex items-center gap-1 text-sm">
                <Link href={docs()} className="hidden rounded-md px-3 py-2 text-muted-foreground hover:text-foreground sm:block">
                    API docs
                </Link>
                {auth.user ? (
                    <Link href={inboxes()} className="rounded-full bg-foreground px-4 py-2 font-medium text-background">
                        Your inboxes
                    </Link>
                ) : (
                    <>
                        <Link href={login()} className="rounded-md px-3 py-2 text-muted-foreground hover:text-foreground">
                            Log in
                        </Link>
                        <Link href={register()} className="rounded-full bg-foreground px-4 py-2 font-medium text-background">
                            Sign up free
                        </Link>
                    </>
                )}
            </nav>
        </header>
    );
}

export function SiteFooter() {
    return (
        <footer className="border-t">
            <div className="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center">
                <p>
                    Inbox Lab is Day 11 of The Daily Ship: one product a day, built by{' '}
                    <a href="https://x.com/ejike_pius" className="font-medium text-foreground hover:text-primary">Ejike Pius</a>.
                </p>
                <p className="sm:ml-auto">
                    <a href="https://github.com/pius-developer/inbox-lab" className="hover:text-foreground">Source on GitHub</a>
                </p>
            </div>
        </footer>
    );
}
