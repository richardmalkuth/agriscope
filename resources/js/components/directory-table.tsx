import { Link } from '@inertiajs/react';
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
        <div className="overflow-x-auto rounded-md border">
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
