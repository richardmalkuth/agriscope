import { Head, Link } from '@inertiajs/react';
import { PageHeader, PageLayout } from '@/components/page-layout';
import DirectoryTable from '@/components/directory-table';
import { create } from '@/routes/help/revisions';

type Guide = {
    id: number;
    title: string;
    version: number;
    audience: string;
    pending: boolean;
};

export default function HelpRevisions({ guides }: { guides: Guide[] }) {
    return (
        <PageLayout>
            <Head title="Guide revisions" />
            <PageHeader
                title="Guide revisions"
                description="Propose an update to a published guide in the shared AgriScope library."
            />
            <DirectoryTable
                label="Published guides"
                columns={['Guide', 'Audience', 'Live version', 'Revision']}
                empty={
                    guides.length
                        ? undefined
                        : 'A System Administrator must publish the first version of a guide before it can be revised.'
                }
            >
                {guides.map((guide) => (
                    <tr key={guide.id}>
                        <td>{guide.title}</td>
                        <td>
                            {guide.audience === 'staff'
                                ? 'Staff'
                                : 'Customer portal'}
                        </td>
                        <td>{guide.version}</td>
                        <td>
                            {guide.pending ? (
                                'Awaiting review'
                            ) : (
                                <Link
                                    className="underline"
                                    href={create(guide.id)}
                                >
                                    Draft revision
                                </Link>
                            )}
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
        </PageLayout>
    );
}
