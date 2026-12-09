import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export function DirectoryHeader({
    title,
    organization,
    children,
}: {
    title: string;
    organization: string;
    children?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-center justify-between gap-4 border-b pb-5">
            <div>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    {organization}
                </p>
            </div>
            {children}
        </header>
    );
}

export function DirectoryStatus({ archived }: { archived: boolean }) {
    return (
        <Badge
            variant={archived ? 'secondary' : 'outline'}
            className={
                archived
                    ? undefined
                    : 'border-emerald-600/30 text-emerald-700 dark:text-emerald-400'
            }
        >
            {archived ? 'Archived' : 'Active'}
        </Badge>
    );
}

export function DirectoryFormActions({
    label,
    cancelUrl,
    processing,
}: {
    label: string;
    cancelUrl: string;
    processing: boolean;
}) {
    return (
        <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
            <Button type="submit" disabled={processing}>
                {label}
            </Button>
            <Button asChild variant="outline">
                <Link href={cancelUrl}>Cancel</Link>
            </Button>
        </div>
    );
}
