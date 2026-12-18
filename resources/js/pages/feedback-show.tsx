import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import PageHelp, { type HelpLink } from '@/components/page-help';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { create as createIssue } from '@/routes/issues/feedback';
import { show as showIssue } from '@/routes/issues';
import { index as portalIndex } from '@/routes/portal-feedback';
import { index as staffIndex, respond } from '@/routes/staff-feedback';
import type { FeedbackCustomer, FeedbackRow } from '@/types/feedback';
export default function FeedbackShow({
    organizationId,
    customer,
    record,
    canRespond,
    linkedIssueId,
    canCreateIssue,
    helpSections = [],
}: {
    organizationId: number;
    customer: FeedbackCustomer | null;
    record: FeedbackRow & { description: string; response: string | null };
    canRespond: boolean;
    linkedIssueId?: number | null;
    canCreateIssue?: boolean;
    helpSections?: HelpLink[];
}) {
    const title = `Delivery feedback #${record.id}`;
    return (
        <PageLayout>
            <Head title={title} />
            <PageHeader
                title={title}
                description={
                    record.customer.name +
                    ' · ' +
                    record.site.code +
                    ' · ' +
                    record.site.name
                }
            />
            <PageContent>
                <section className="space-y-2">
                    <Heading
                        variant="small"
                        title="Delivery issue"
                        description={new Date(
                            record.created_at,
                        ).toLocaleDateString()}
                    />
                    <p className="break-words whitespace-pre-wrap">
                        {record.description}
                    </p>
                </section>
                {!customer && (linkedIssueId || canCreateIssue) && (
                    <Button asChild variant="outline">
                        <Link
                            href={
                                linkedIssueId
                                    ? showIssue([organizationId, linkedIssueId])
                                    : createIssue([organizationId, record.id])
                            }
                        >
                            {linkedIssueId
                                ? 'View linked issue'
                                : 'Create operational issue'}
                        </Link>
                    </Button>
                )}
                {record.responded_at ? (
                    <section className="space-y-2">
                        <Heading
                            variant="small"
                            title="Staff response"
                            description={new Date(
                                record.responded_at,
                            ).toLocaleDateString()}
                        />
                        <p className="break-words whitespace-pre-wrap">
                            {record.response}
                        </p>
                    </section>
                ) : canRespond ? (
                    <Form
                        {...respond.form([organizationId, record.id])}
                        className="grid gap-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Label htmlFor="response">
                                    Response to customer
                                </Label>
                                <textarea
                                    id="response"
                                    name="response"
                                    rows={5}
                                    maxLength={4000}
                                    required
                                    className="rounded-md border bg-background p-2"
                                />
                                <InputError message={errors.response} />
                                <Button disabled={processing} className="w-fit">
                                    Publish response
                                </Button>
                            </>
                        )}
                    </Form>
                ) : (
                    <p>Awaiting staff response.</p>
                )}
                {!customer && (
                    <PageHelp
                        sections={helpSections}
                        organizationId={organizationId}
                    />
                )}
                <Link
                    className="underline"
                    href={
                        customer
                            ? portalIndex([organizationId, customer.id])
                            : staffIndex(organizationId)
                    }
                >
                    Back to feedback
                </Link>
            </PageContent>
        </PageLayout>
    );
}
