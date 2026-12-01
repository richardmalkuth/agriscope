import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/portal-feedback';
import type { CodedRecord } from '@/types';
import type { FeedbackCustomer } from '@/types/feedback';
export default function FeedbackCreate({
    organizationId,
    customer,
    sites,
}: {
    organizationId: number;
    customer: FeedbackCustomer;
    sites: CodedRecord[];
}) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title="Submit delivery feedback" />
            <Heading
                title="Submit delivery feedback"
                description={customer.name}
            />
            {sites.length ? (
                <Form
                    {...store.form([organizationId, customer.id])}
                    className="grid gap-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="site">Operational Site</Label>
                            <select
                                className="rounded-md border bg-background p-2"
                                required
                                name="operational_site_id"
                                id="site"
                                defaultValue=""
                            >
                                <option disabled value="">
                                    Select a site
                                </option>
                                {sites.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} · {s.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.operational_site_id} />
                            <Label htmlFor="description">
                                Describe the delivery issue
                            </Label>
                            <textarea
                                id="description"
                                name="description"
                                rows={5}
                                required
                                maxLength={4000}
                                className="rounded-md border bg-background p-2"
                            />
                            <InputError message={errors.description} />
                            <Button className="w-fit" disabled={processing}>
                                Submit feedback
                            </Button>
                        </>
                    )}
                </Form>
            ) : (
                <p>
                    No published sites are available for your customer account.
                </p>
            )}
            <Link
                href={index([organizationId, customer.id])}
                className="underline"
            >
                Back to delivery feedback
            </Link>
        </main>
    );
}
