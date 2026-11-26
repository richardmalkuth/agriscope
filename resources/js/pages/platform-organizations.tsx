import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { store, updateWorkflow } from '@/routes/platform/organizations';

type Props = {
    organizations: { id: number; name: string; enabled_workflows: string[] }[];
    workflows: Record<string, string>;
    created: string | null;
};

export default function PlatformOrganizations({
    organizations,
    workflows,
    created,
}: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Manage organizations" />
            <Heading
                title="Manage organizations"
                description="Create an organization and appoint its first administrator."
            />
            <Form {...store.form()} resetOnSuccess className="grid gap-3">
                {({ errors, processing }) => (
                    <>
                        <Label htmlFor="name">Organization name</Label>
                        <Input id="name" name="name" required maxLength={255} />
                        <InputError message={errors.name} />
                        <Label htmlFor="administrator_email">
                            First administrator’s verified email
                        </Label>
                        <Input
                            id="administrator_email"
                            name="administrator_email"
                            type="email"
                            required
                            maxLength={255}
                        />
                        <InputError message={errors.administrator_email} />
                        <Button className="w-fit" disabled={processing}>
                            Create organization
                        </Button>
                    </>
                )}
            </Form>
            {created && (
                <p role="status">
                    {created} was created and its administrator was appointed.
                </p>
            )}
            <section>
                <Heading variant="small" title="Organizations" />
                <ul>
                    {organizations.map((organization) => (
                        <li className="border-b py-2" key={organization.id}>
                            <h3 className="font-medium">{organization.name}</h3>
                            <ul className="divide-y">
                                {Object.entries(workflows).map(
                                    ([key, label]) => {
                                        const enabled =
                                            organization.enabled_workflows.includes(
                                                key,
                                            );
                                        return (
                                            <li
                                                key={key}
                                                className="flex items-center justify-between gap-4 py-2"
                                            >
                                                <span>
                                                    {label} ·{' '}
                                                    {enabled
                                                        ? 'Enabled'
                                                        : 'Disabled'}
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
                                                                value={
                                                                    enabled
                                                                        ? '0'
                                                                        : '1'
                                                                }
                                                            />
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    processing
                                                                }
                                                                aria-label={`${enabled ? 'Disable' : 'Enable'} ${label} for ${organization.name}`}
                                                            >
                                                                {enabled
                                                                    ? 'Disable'
                                                                    : 'Enable'}
                                                            </Button>
                                                        </>
                                                    )}
                                                </Form>
                                            </li>
                                        );
                                    },
                                )}
                            </ul>
                        </li>
                    ))}
                </ul>
            </section>
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </main>
    );
}
