import { router, usePage } from '@inertiajs/react';
import { useState, useEffect, type ReactNode } from 'react';

export function PageLayout({ children }: { children: ReactNode }) {
    const notice = usePage<{ notice?: string }>().props.notice;
    const [filtering, setFiltering] = useState(false);
    const [loading, setLoading] = useState(false);
    useEffect(() => {
        let pending = 0;
        let timer: ReturnType<typeof setTimeout>;
        const start = router.on('start', (event) => {
            const visit = event.detail.visit;
            const samePage =
                visit.method === 'get' &&
                visit.url.pathname === window.location.pathname;
            if (++pending === 1) {
                timer = setTimeout(() => {
                    setFiltering(samePage);
                    setLoading(true);
                }, 250);
            }
        });
        const finish = router.on('finish', () => {
            pending = Math.max(0, pending - 1);
            if (!pending) {
                clearTimeout(timer);
                setLoading(false);
            }
        });
        return () => {
            start();
            finish();
            clearTimeout(timer);
        };
    }, []);
    return (
        <div className="w-full min-w-0 space-y-5 p-4 sm:p-6">
            {loading && (
                <div
                    role="status"
                    className="fixed top-4 right-4 z-50 flex items-center gap-3 rounded-lg border bg-card p-3 text-sm shadow"
                >
                    <span className="h-2 w-12 rounded bg-emerald-500 motion-safe:animate-pulse" />
                    Loading…
                </div>
            )}
            {notice && (
                <p
                    role="status"
                    className="rounded-lg border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm"
                >
                    {notice}
                </p>
            )}
            {loading && filtering && (
                <div
                    aria-hidden
                    className="pointer-events-none fixed inset-x-4 bottom-4 z-40 mx-auto grid max-w-3xl grid-cols-3 gap-3 rounded-xl border bg-card p-4 shadow-lg"
                >
                    {[1, 2, 3].map((key) => (
                        <div
                            key={key}
                            className="space-y-2 motion-safe:animate-pulse"
                        >
                            <div className="h-2 w-2/3 rounded bg-muted" />
                            <div className="h-6 rounded bg-muted" />
                        </div>
                    ))}
                </div>
            )}
            {children}
        </div>
    );
}

export function PageHeader({
    title,
    description,
    actions,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0 space-y-1">
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </header>
    );
}

export function PageContent({ children }: { children: ReactNode }) {
    return (
        <section className="w-full min-w-0 space-y-5 rounded-xl border bg-card p-4 sm:p-6">
            {children}
        </section>
    );
}
