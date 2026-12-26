import { Link, useForm } from '@inertiajs/react';
import { archive } from '@/routes/directory';
import type { ReactNode } from 'react';

export type DirectoryPage<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export function DirectoryActions({
    name,
    viewUrl,
    editUrl,
}: {
    name: string;
    viewUrl: string;
    editUrl: string;
}) {
    return (
        <div className="flex gap-3">
            <Link
                href={viewUrl}
                aria-label={`View ${name}`}
                className="underline"
            >
                View
            </Link>
            <Link
                href={editUrl}
                aria-label={`Edit ${name}`}
                className="underline"
            >
                Edit
            </Link>
        </div>
    );
}

export function DirectoryArchiveAction({
    organizationId,
    directory,
    id,
    name,
    archived,
}: {
    organizationId: number;
    directory: 'customers' | 'growers' | 'operational-sites';
    id: number;
    name: string;
    archived: boolean;
}) {
    const form = useForm({ archived: !archived });
    const effect =
        directory === 'customers'
            ? 'This revokes portal access, pending invitations, and publications.'
            : directory === 'operational-sites'
              ? 'This withdraws site publications and blocks new entries.'
              : 'All sites must be archived first.';
    return (
        <>
            <button
                type="button"
                className="underline"
                disabled={form.processing}
                aria-label={`${archived ? 'Restore' : 'Archive'} ${name}`}
                onClick={() => {
                    if (
                        archived ||
                        window.confirm(`Archive ${name}? ${effect}`)
                    ) {
                        form.transform(() => ({ archived: !archived }));
                        form.put(archive.url([organizationId, directory, id]), {
                            preserveScroll: true,
                        });
                    }
                }}
            >
                {archived ? 'Restore' : 'Archive'}
            </button>
            {form.errors.archived && <p role="alert">{form.errors.archived}</p>}
        </>
    );
}

export function DirectoryPagination({
    prev_page_url,
    next_page_url,
}: Pick<DirectoryPage<unknown>, 'prev_page_url' | 'next_page_url'>) {
    if (!prev_page_url && !next_page_url) return null;
    return (
        <nav aria-label="Directory pages" className="flex gap-4">
            {prev_page_url && (
                <Link href={prev_page_url} className="underline">
                    Previous
                </Link>
            )}
            {next_page_url && (
                <Link href={next_page_url} className="underline">
                    Next
                </Link>
            )}
        </nav>
    );
}

export default function DirectoryTable({
    label,
    columns,
    empty,
    children,
}: {
    label: string;
    columns: string[];
    empty?: string;
    children: ReactNode;
}) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            className="max-w-full overflow-x-auto rounded-md border bg-card"
        >
            <table aria-label={label} className="w-full text-left text-sm">
                <thead className="bg-muted">
                    <tr>
                        {columns.map((column) => (
                            <th
                                scope="col"
                                key={column}
                                className="px-4 py-3 font-medium"
                            >
                                {column}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y [&_td]:px-4 [&_td]:py-3">
                    {empty ? (
                        <tr>
                            <td
                                colSpan={columns.length}
                                className="text-muted-foreground"
                            >
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        children
                    )}
                </tbody>
            </table>
        </div>
    );
}
