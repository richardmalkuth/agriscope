import { Form, Head, Link } from '@inertiajs/react';
import DirectoryTable from '@/components/directory-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { confirm, create } from '@/routes/production/entry';
import { history } from '@/routes/production';
import type { CodedRecord } from '@/types';

type Props = {
    organization: { id: number; name: string };
    farm: CodedRecord;
    draft: {
        token: string;
        year: number;
        week: number;
        changes: {
            id: number;
            code: string;
            grade: string;
            before: string | null;
            after: string;
        }[];
    };
};
export default function WeeklyProductionReview({
    organization,
    farm,
    draft,
}: Props) {
    return (
        <main className="max-w-4xl space-y-6 p-6">
            <Head title="Review weekly production" />
            <Heading
                title="Review weekly production"
                description={`${organization.name} · ${farm.code} · ${farm.name} · ${draft.year}-W${String(draft.week).padStart(2, '0')}`}
            />
            <DirectoryTable
                label="Proposed changes"
                columns={['Item', 'Grade', 'Recorded boxes', 'Proposed boxes']}
            >
                {draft.changes.map((row) => (
                    <tr key={row.id}>
                        <td>{row.code}</td>
                        <td>{row.grade}</td>
                        <td>{row.before ?? 'Unreported'}</td>
                        <td>{row.after}</td>
                    </tr>
                ))}
            </DirectoryTable>
            <Form {...confirm.form([organization.id, draft.token])}>
                {({ errors, processing }) => (
                    <div className="space-y-3">
                        <InputError
                            message={errors.entries ?? errors.farm_id}
                        />
                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={processing}>
                                Confirm production
                            </Button>
                            <Link
                                href={create(organization.id, {
                                    query: { edit: draft.token },
                                })}
                                className="underline"
                            >
                                Edit entries
                            </Link>
                            <Link
                                href={history(organization.id)}
                                className="underline"
                            >
                                Back to history
                            </Link>
                        </div>
                    </div>
                )}
            </Form>
        </main>
    );
}
