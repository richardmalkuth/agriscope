import { Head, Link } from '@inertiajs/react';
import GuideSections, { type GuideSection } from '@/components/guide-sections';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { customer, staff } from '@/routes/help';

export default function HelpGuide({
    guide,
    sections,
    query,
    sectionSelected,
    results,
    organizationId,
    customerId,
    backLabel,
    backUrl,
}: {
    guide: { title: string; version: number };
    sections: GuideSection[];
    query: string;
    sectionSelected: boolean;
    results: { anchor: string; heading: string; excerpt: string }[];
    organizationId: number;
    customerId: number | null;
    backLabel: string;
    backUrl: string;
}) {
    const source =
        customerId === null
            ? staff.url(organizationId)
            : customer.url([organizationId, customerId]);
    return (
        <main className="max-w-3xl space-y-6 p-6">
            <Head title={guide.title} />
            <Link href={backUrl} className="underline">
                {backLabel}
            </Link>
            <Heading
                title={guide.title}
                description={`AgriScope help · Version ${guide.version}`}
            />
            <form
                action={source}
                method="get"
                role="search"
                className="space-y-2"
            >
                <label htmlFor="help-query" className="font-medium">
                    Search this guide
                </label>
                <div className="flex gap-2">
                    <Input
                        id="help-query"
                        name="q"
                        type="search"
                        defaultValue={query}
                        maxLength={160}
                    />
                    <Button type="submit">Search</Button>
                </div>
            </form>
            {sectionSelected && !query && (
                <Link href={source} className="underline">
                    View full guide
                </Link>
            )}
            {query ? (
                <section className="space-y-4">
                    <h2 className="font-semibold">Results for “{query}”</h2>
                    {results.length === 0 && (
                        <p>No matching sections. Try another search term.</p>
                    )}
                    <ul className="space-y-3">
                        {results.map((result) => (
                            <li key={result.anchor}>
                                <a
                                    className="font-medium underline"
                                    href={source + '#' + result.anchor}
                                >
                                    {result.heading}
                                </a>
                                <p>{result.excerpt}</p>
                            </li>
                        ))}
                    </ul>
                    <Link href={source} className="underline">
                        View full guide
                    </Link>
                </section>
            ) : (
                <GuideSections sections={sections} />
            )}
        </main>
    );
}
