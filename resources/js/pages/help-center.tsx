import { Form, Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/help';

type Guide = {
    title: string;
    url: string;
    customer: string | null;
    results: { anchor: string; heading: string; excerpt: string }[];
};

export default function HelpCenter({
    organizationId,
    query,
    guides,
}: {
    organizationId: number;
    query: string;
    guides: Guide[];
}) {
    return (
        <PageLayout>
            <Head title="Help Center" />
            <PageHeader title="Help Center" />
            <PageContent>
                <Form
                    {...index.form(organizationId)}
                    key={JSON.stringify([organizationId, query])}
                    role="search"
                    className="space-y-2"
                >
                    <Label htmlFor="help-search">Search guides</Label>
                    <div className="flex gap-2">
                        <Input
                            id="help-search"
                            type="search"
                            name="q"
                            defaultValue={query}
                            maxLength={160}
                        />
                        <Button type="submit">Search</Button>
                    </div>
                </Form>
                {query && (
                    <Link className="underline" href={index(organizationId)}>
                        Browse all guides
                    </Link>
                )}
                <h2 className="font-semibold">
                    {query ? `Results for “${query}”` : 'Available guides'}
                </h2>
                {guides.length === 0 && (
                    <p>
                        {query
                            ? 'No matching sections. Try another search term.'
                            : 'There are no published guides available to you in this organization.'}
                    </p>
                )}
                {guides.map((guide) => (
                    <section key={guide.url} className="space-y-2">
                        <h3 className="font-medium">
                            <Link href={guide.url} className="underline">
                                {guide.title}
                            </Link>
                        </h3>
                        {guide.customer && <p>{guide.customer}</p>}
                        {guide.results.length > 0 && (
                            <ul className="space-y-3">
                                {guide.results.map((result) => (
                                    <li key={result.anchor}>
                                        <Link
                                            className="underline"
                                            href={
                                                guide.url +
                                                '?' +
                                                new URLSearchParams({
                                                    section: result.anchor,
                                                })
                                            }
                                        >
                                            {result.heading}
                                        </Link>
                                        <p>{result.excerpt}</p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </PageContent>
        </PageLayout>
    );
}
