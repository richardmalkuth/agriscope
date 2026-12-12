import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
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
        <main className="max-w-5xl space-y-5 p-6">
            <Head title="Saved inspection" />
            <Heading
                title="Saved inspection submission"
                description={filename}
            />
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
        </main>
    );
}
