import { PageHeader, PageLayout } from '@/components/page-layout';
import InspectionBoxList, {
    type InspectionBox,
} from '@/components/inspection-box-list';
import { Button } from '@/components/ui/button';
import { Head, Link, useForm } from '@inertiajs/react';
import DirectoryTable from '@/components/directory-table';
import { show, confirm, submission } from '@/routes/inspection-upload';
import type { PreviewSummary } from './inspection-preview-history';
export default function Detail({
    organization,
    preview,
}: {
    organization: { id: number; name: string };
    preview: PreviewSummary & {
        submissionId: number | null;
        boxes: InspectionBox[];
        errors: {
            row: number;
            field: string;
            reason: string;
            submissionId?: number;
        }[];
    };
}) {
    const form = useForm<{ confirmation?: string }>({});
    return (
        <PageLayout>
            <Head title="Inspection preview" />
            <PageHeader
                title={preview.filename}
                description={
                    preview.iso_year +
                    ' W' +
                    preview.iso_week +
                    ' · ' +
                    preview.created_at
                }
            />
            <h2>{preview.ready ? 'Passed validation' : 'Workbook rejected'}</h2>
            <p>{preview.samples} sampled boxes reviewed.</p>
            {preview.submissionId && (
                <Link
                    className="underline"
                    href={submission([organization.id, preview.submissionId])}
                >
                    View saved submission
                </Link>
            )}
            {!preview.submissionId &&
                preview.ready &&
                preview.boxes.length > 0 && (
                    <>
                        <InspectionBoxList boxes={preview.boxes} />
                        <p>
                            Confirmed inspections are final and will appear in
                            the organization’s report.
                        </p>
                        <Button
                            disabled={form.processing}
                            onClick={() =>
                                form.post(
                                    confirm.url([organization.id, preview.id]),
                                )
                            }
                        >
                            Confirm and save {preview.samples} boxes
                        </Button>
                        {form.errors.confirmation && (
                            <p role="alert">{form.errors.confirmation}</p>
                        )}
                    </>
                )}
            {preview.errors.length > 0 && (
                <DirectoryTable
                    label="Validation errors"
                    columns={['Row', 'Field', 'Reason']}
                >
                    {preview.errors.map((error, index) => (
                        <tr key={index}>
                            <td>{error.row || 'File'}</td>
                            <td>{error.field}</td>
                            <td>
                                {error.reason}{' '}
                                {error.submissionId && (
                                    <Link
                                        className="underline"
                                        href={submission([
                                            organization.id,
                                            error.submissionId,
                                        ])}
                                    >
                                        View inspection
                                    </Link>
                                )}
                            </td>
                        </tr>
                    ))}
                </DirectoryTable>
            )}
            <Link className="underline" href={show(organization.id)}>
                Preview another workbook
            </Link>
        </PageLayout>
    );
}
