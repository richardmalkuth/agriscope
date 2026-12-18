import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { SearchableSelect } from '@/components/ui/searchable-select';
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
        <PageLayout>
            <Head title="Submit delivery feedback" />
            <PageHeader
                title="Submit delivery feedback"
                description={customer.name}
            />
            <PageContent>
                {sites.length ? (
                    <Form
                        {...store.form([organizationId, customer.id])}
                        className="grid max-w-2xl gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Label htmlFor="site">Operational Site</Label>
                                <SearchableSelect
                                    id="site"
                                    name="operational_site_id"
                                    required
                                    placeholder="Select a site"
                                    options={sites.map((record) => ({
                                        value: record.id,
                                        label: `${record.code} · ${record.name}`,
                                    }))}
                                />
                                <InputError
                                    message={errors.operational_site_id}
                                />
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
                        No published sites are available for your customer
                        account.
                    </p>
                )}
                <Link
                    href={index([organizationId, customer.id])}
                    className="underline"
                >
                    Back to delivery feedback
                </Link>
            </PageContent>
        </PageLayout>
    );
}
