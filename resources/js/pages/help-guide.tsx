import { Head, Link } from '@inertiajs/react';
import { PageContent, PageHeader, PageLayout } from '@/components/page-layout';
import GuideSections, { type GuideSection } from '@/components/guide-sections';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function HelpGuide({
    guide,
    sections,
    query,
    sectionSelected,
    results,
    guideUrl,
    backLabel,
    backUrl,
}: {
    guide: { title: string; version: number };
    sections: GuideSection[];
    query: string;
    sectionSelected: boolean;
    results: { anchor: string; heading: string; excerpt: string }[];
    guideUrl: string;
    backLabel: string;
    backUrl: string;
}) {
    return (
        <PageLayout>
            <Head title={guide.title} />
            <PageHeader
                title={guide.title}
                description={`AgriScope help · Version ${guide.version}`}
                actions={
                    <Link href={backUrl} className="underline">
                        {backLabel}
                    </Link>
                }
            />
            <PageContent>
                <form
                    action={guideUrl}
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
                    <Link href={guideUrl} className="underline">
                        View full guide
                    </Link>
                )}
                {query ? (
                    <section className="space-y-4">
                        <h2 className="font-semibold">Results for “{query}”</h2>
                        {results.length === 0 && (
                            <p>
                                No matching sections. Try another search term.
                            </p>
                        )}
                        <ul className="space-y-3">
                            {results.map((result) => (
                                <li key={result.anchor}>
                                    <a
                                        className="font-medium underline"
                                        href={guideUrl + '#' + result.anchor}
                                    >
                                        {result.heading}
                                    </a>
                                    <p>{result.excerpt}</p>
                                </li>
                            ))}
                        </ul>
                        <Link href={guideUrl} className="underline">
                            View full guide
                        </Link>
                    </section>
                ) : (
                    <GuideSections sections={sections} />
                )}
            </PageContent>
        </PageLayout>
    );
}
