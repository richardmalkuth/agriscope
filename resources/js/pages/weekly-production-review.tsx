import { Form, Head, Link } from '@inertiajs/react';
import DirectoryTable from '@/components/directory-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { confirm, create } from '@/routes/production/entry';
import { productionEntry } from '@/routes/help';
import { history } from '@/routes/production';
import type { CodedRecord } from '@/types';

type Props = {
    organization: { id: number; name: string };
    farm: CodedRecord;
    hasRecoveryGuide: boolean;
    draft: {
        outdated?: boolean;
        token: string;
        year: number;
        week: number;
        changes: {
            id: number;
            specification: string;
            grade: string;
            before: string | null;
            after: string;
        }[];
    };
};
export default function WeeklyProductionReview({
    organization,
    farm,
    hasRecoveryGuide,
    draft,
}: Props) {
    return (
        <main className="max-w-4xl space-y-6 p-6">
            <Head title="Review weekly production" />
            <Heading
                title="Review weekly production"
                description={`${organization.name} · ${farm.code} · ${farm.name} · ${draft.year}-W${String(draft.week).padStart(2, '0')}`}
            />
            {draft.outdated && (
                <section aria-label="Outdated preview" className="space-y-2">
                    <h2 className="font-semibold">
                        This preview is out of date
                    </h2>
                    <p>
                        A recorded quantity or catalog item changed. None of
                        your proposed changes were saved. Select Edit entries,
                        then preview again to compare your totals with the
                        latest records.
                    </p>
                    {hasRecoveryGuide && (
                        <a
                            className="underline"
                            href={productionEntry.url(organization.id, {
                                query: { section: 'section-4' },
                            })}
                            target="_blank"
                            rel="noopener"
                        >
                            How to recover from an outdated preview{' '}
                            <span className="sr-only">
                                (opens in a new tab)
                            </span>
                        </a>
                    )}
                </section>
            )}
            <DirectoryTable
                label={draft.outdated ? 'Previous preview' : 'Proposed changes'}
                columns={[
                    'Specification',
                    'Grade',
                    'Recorded boxes',
                    'Proposed boxes',
                ]}
            >
                {draft.changes.map((row) => (
                    <tr key={row.id}>
                        <td>{row.specification}</td>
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
                            message={
                                errors.farm_id ??
                                (draft.outdated ? undefined : errors.entries)
                            }
                        />
                        <div className="flex flex-wrap items-center gap-3">
                            {!draft.outdated && (
                                <Button disabled={processing}>
                                    Confirm production
                                </Button>
                            )}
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
