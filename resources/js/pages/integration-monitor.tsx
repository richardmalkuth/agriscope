import { Form, Head, Link } from '@inertiajs/react';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/integration-monitor';
import { detail as inspectionDetail } from '@/routes/inspection-upload';

const workflowLabels = {
    production: 'Weekly Production',
    estimate: 'Production Estimates',
    inspection: 'Pre-departure Inspection',
};
const statusLabels = {
    processing: 'Validating',
    ready: 'Ready for confirmation',
    confirmed: 'Confirmed',
    rejected: 'Rejected',
    failed: 'Processing failed',
};

type Workflow = keyof typeof workflowLabels;
type Status = keyof typeof statusLabels;
type Run = {
    id: number;
    workflow: Workflow;
    status: Status;
    filename: string;
    week: string | null;
    uploader: string | null;
    entries: number | null;
    validationMs: number | null;
    createdAt: string;
    confirmedAt: string | null;
    errorCount: number;
    errors: string[];
    inspectionPreviewId: number | null;
};

const selectClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm sm:w-auto';

export default function IntegrationMonitor({
    organizationId,
    teamView,
    workflows,
    filters,
    runs,
}: {
    organizationId: number;
    teamView: boolean;
    workflows: Workflow[];
    filters: { workflow?: Workflow; status?: Status };
    runs: DirectoryPage<Run>;
}) {
    return (
        <main className="mx-auto w-full max-w-6xl space-y-5 p-4 sm:p-6">
            <Head title="Integration Monitor" />
            <Heading
                title="Integration Monitor"
                description={
                    teamView
                        ? 'Workbook imports in the selected organization'
                        : 'Your workbook imports'
                }
            />
            <Form
                key={`${filters.workflow ?? ''}:${filters.status ?? ''}`}
                {...index.form(organizationId)}
                className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="workflow">Workflow</Label>
                    <select
                        id="workflow"
                        name="workflow"
                        defaultValue={filters.workflow ?? ''}
                        className={selectClass}
                    >
                        <option value="">All workflows</option>
                        {workflows.map((workflow) => (
                            <option key={workflow} value={workflow}>
                                {workflowLabels[workflow]}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="status">Status</Label>
                    <select
                        id="status"
                        name="status"
                        defaultValue={filters.status ?? ''}
                        className={selectClass}
                    >
                        <option value="">All statuses</option>
                        {Object.entries(statusLabels).map(([status, label]) => (
                            <option key={status} value={status}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <Button type="submit" variant="outline">
                    Apply filters
                </Button>
            </Form>
            <DirectoryTable
                label="Workbook import runs"
                columns={[
                    'Workbook',
                    'Week',
                    'Uploaded by',
                    'Status',
                    'Results',
                ]}
                empty={
                    runs.data.length
                        ? undefined
                        : 'No workbook imports match these filters.'
                }
            >
                {runs.data.map((run) => (
                    <tr key={run.id}>
                        <td className="min-w-48">
                            <p className="text-xs text-muted-foreground">
                                {workflowLabels[run.workflow]}
                            </p>
                            <p className="font-medium wrap-anywhere">
                                {run.filename}
                            </p>
                        </td>
                        <td className="whitespace-nowrap tabular-nums">
                            {run.week ?? '—'}
                        </td>
                        <td className="min-w-32">
                            <p>{run.uploader ?? 'Former user'}</p>
                            <p className="text-xs text-muted-foreground">
                                {run.createdAt}
                            </p>
                        </td>
                        <td className="whitespace-nowrap">
                            <Badge
                                variant={
                                    run.status === 'rejected' ||
                                    run.status === 'failed'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {statusLabels[run.status]}
                            </Badge>
                            {run.confirmedAt && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {run.confirmedAt}
                                </p>
                            )}
                        </td>
                        <td className="min-w-48 space-y-1">
                            <p className="text-xs text-muted-foreground tabular-nums">
                                {run.entries !== null
                                    ? `${run.entries} ${run.workflow === 'inspection' ? 'samples' : 'changes'}`
                                    : '—'}
                                {run.validationMs !== null &&
                                    ` · ${run.validationMs.toLocaleString()} ms`}
                            </p>
                            {run.errorCount > 0 && run.errors.length === 0 && (
                                <p className="text-sm">
                                    {run.errorCount}{' '}
                                    {run.errorCount === 1 ? 'error' : 'errors'}
                                </p>
                            )}
                            {run.errors.length > 0 && (
                                <details>
                                    <summary className="cursor-pointer font-medium">
                                        {run.errorCount}{' '}
                                        {run.errorCount === 1
                                            ? 'error'
                                            : 'errors'}
                                    </summary>
                                    <ul className="mt-2 list-disc space-y-1 pl-4 text-xs text-muted-foreground">
                                        {run.errors.map((error, index) => (
                                            <li key={index}>{error}</li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                            {run.inspectionPreviewId !== null && (
                                <Link
                                    className="text-xs underline underline-offset-2"
                                    href={inspectionDetail([
                                        organizationId,
                                        run.inspectionPreviewId,
                                    ])}
                                >
                                    View inspection preview
                                </Link>
                            )}
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...runs} />
        </main>
    );
}
