import type { ReactNode } from 'react';

export function PageLayout({ children }: { children: ReactNode }) {
    return (
        <div className="w-full min-w-0 space-y-5 p-4 sm:p-6">{children}</div>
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
