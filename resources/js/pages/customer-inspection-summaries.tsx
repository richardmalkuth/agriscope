import { Head } from '@inertiajs/react';
import DirectoryTable, {
    DirectoryPagination,
    type DirectoryPage,
} from '@/components/directory-table';
import Heading from '@/components/heading';

type Summary = {
    farmId: number;
    code: string;
    name: string;
    week: string;
    start: string;
    end: string;
    boxes: number;
    score: number;
    defects: { code: string; name: string; total: number }[];
};

export default function CustomerInspectionSummaries({
    customer,
    summaries,
}: {
    customer: { id: number; name: string };
    summaries: DirectoryPage<Summary>;
}) {
    return (
        <main className="w-full min-w-0 space-y-5 p-4 sm:p-6">
            <Head title="Inspection summaries" />
            <Heading title="Inspection summaries" description={customer.name} />
            <DirectoryTable
                label="Published farm inspection summaries"
                columns={[
                    'Farm',
                    'Week',
                    'Sampled boxes',
                    'Overall score',
                    'Top 5 defects',
                ]}
                empty="No inspection summaries have been published for this customer."
            >
                {summaries.data.map((summary) => (
                    <tr key={`${summary.farmId}:${summary.week}`}>
                        <td>
                            <strong>{summary.name}</strong>
                            <div className="text-muted-foreground">
                                {summary.code}
                            </div>
                        </td>
                        <td>
                            {summary.week}
                            <div className="text-muted-foreground">
                                {summary.start} to {summary.end}
                            </div>
                        </td>
                        <td>{summary.boxes}</td>
                        <td>{summary.score}%</td>
                        <td>
                            {summary.defects.length > 0 ? (
                                <ol className="space-y-1">
                                    {summary.defects.map((defect) => (
                                        <li key={defect.code}>
                                            {defect.name} · {defect.total}
                                        </li>
                                    ))}
                                </ol>
                            ) : (
                                'No defects recorded'
                            )}
                        </td>
                    </tr>
                ))}
            </DirectoryTable>
            <DirectoryPagination {...summaries} />
        </main>
    );
}
