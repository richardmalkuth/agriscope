import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { index, invite } from '@/routes/access-reviews';
export default function MemberInvitation({
    organization,
    roles,
}: {
    organization: { id: number; name: string };
    roles: string[];
}) {
    return (
        <PageLayout>
            <Head title="Invite a member" />
            <PageHeader title="Invite a member" />
            <PageContent>
                <Form
                    {...invite.form(organization.id)}
                    resetOnSuccess
                    className="grid max-w-2xl gap-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <label>
                                Email address{' '}
                                <input
                                    name="email"
                                    type="email"
                                    required
                                    className="rounded border p-2"
                                />
                            </label>
                            <InputError message={errors.email} />
                            <label>
                                Grant role{' '}
                                <select
                                    name="role"
                                    className="rounded border p-2"
                                >
                                    {roles.map((role) => (
                                        <option key={role}>{role}</option>
                                    ))}
                                </select>
                            </label>
                            <InputError message={errors.role} />
                            <Button className="w-fit" disabled={processing}>
                                Send invitation
                            </Button>
                        </>
                    )}
                </Form>
                <Link className="underline" href={index(organization.id)}>
                    Back to members
                </Link>
            </PageContent>
        </PageLayout>
    );
}
