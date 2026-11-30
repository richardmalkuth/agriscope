import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { dashboard } from '@/routes';

type Props = {
    customer: string;
    role: string;
    sites: { id: number; name: string; code: string }[];
};

export default function CustomerPortal({ customer, role, sites }: Props) {
    return (
        <main className="max-w-2xl space-y-6 p-6">
            <Head title={customer} />
            <Heading title={customer} description={role} />
            <section className="space-y-2">
                <Heading variant="small" title="Published Operational Sites" />
                {sites.length ? (
                    <ul className="divide-y">
                        {sites.map((site) => (
                            <li key={site.id} className="py-2">
                                {site.name} ({site.code})
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>No sites are published within your access scope.</p>
                )}
            </section>
            <Link href={dashboard()} className="underline">
                Back to dashboard
            </Link>
        </main>
    );
}
