import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/page-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export function DirectoryHeader({
    title,
    children,
}: {
    title: string;
    children?: ReactNode;
}) {
    return <PageHeader title={title} actions={children} />;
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
