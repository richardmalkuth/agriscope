import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { index, updateWorkflow } from '@/routes/platform/organizations';
export default function EditOrganization({
    organization,
    workflows,
}: {
    organization: { id: number; name: string; enabled_workflows: string[] };
    workflows: Record<string, string>;
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Edit workflows" />
            <Heading title="Edit workflows" description={organization.name} />
            <ul className="divide-y">
                {Object.entries(workflows).map(([key, label]) => {
                    const enabled =
                        organization.enabled_workflows.includes(key);
                    return (
                        <li
                            key={key}
                            className="flex items-center justify-between gap-4 py-2"
                        >
                            <span>
                                {label} · {enabled ? 'Enabled' : 'Disabled'}
                            </span>
                            <Form
                                {...updateWorkflow.form([organization.id, key])}
                                options={{
                                    preserveScroll: true,
                                }}
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="enabled"
                                            value={enabled ? '0' : '1'}
                                        />
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                            aria-label={`${enabled ? 'Disable' : 'Enable'} ${label} for ${organization.name}`}
                                        >
                                            {enabled ? 'Disable' : 'Enable'}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </li>
                    );
                })}
            </ul>
            <Link className="underline" href={index()}>
                Back to organizations
            </Link>
        </main>
    );
}
