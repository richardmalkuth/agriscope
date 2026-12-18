import { Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import InspectionBoxList, {
    type InspectionBox,
} from '@/components/inspection-box-list';
import { report } from '@/routes/inspection-upload';
export default function Submission({
    organizationId,
    filename,
    week,
    boxes,
}: {
    organizationId: number;
    filename: string;
    week: string;
    boxes: InspectionBox[];
}) {
    return (
        <PageLayout>
            <Head title="Saved inspection" />
            <PageHeader
                title="Saved inspection submission"
                description={filename}
            />
            <PageContent>
                <p>
                    {boxes.length} boxes saved for {week}.
                </p>
                <Link
                    className="underline"
                    href={report(organizationId, { query: { week } })}
                >
                    View inspection report
                </Link>
                <InspectionBoxList boxes={boxes} />
            </PageContent>
        </PageLayout>
    );
}
