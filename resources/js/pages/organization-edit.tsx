import { Form, Head } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import { updateWorkflow } from '@/routes/platform/organizations';
export default function EditOrganization({
    organization,
    workflows,
}: {
    organization: { id: number; name: string; enabled_workflows: string[] };
    workflows: Record<string, string>;
}) {
    return (
        <PageLayout>
            <Head title="Edit workflows" />
            <PageHeader
                title="Edit workflows"
                description={organization.name}
            />
            <PageContent>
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
                                    {...updateWorkflow.form([
                                        organization.id,
                                        key,
                                    ])}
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
            </PageContent>
        </PageLayout>
    );
}
