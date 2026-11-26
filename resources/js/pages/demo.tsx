import { Head, Link } from '@inertiajs/react';
import { home } from '@/routes';

export default function Demo() {
    return (
        <main className="mx-auto max-w-3xl space-y-6 p-6">
            <Head title="Explore AgriScope" />
            <header>
                <p className="text-sm text-muted-foreground">
                    AgriScope · Fictional demo
                </p>
                <h1 className="text-2xl font-semibold">Weekly production</h1>
                <p>Canopy Grove Farm · Week 46, 2026</p>
            </header>
            <table className="w-full text-left">
                <caption className="sr-only">
                    Harvest by block and commodity
                </caption>
                <thead>
                    <tr>
                        <th>Farm block</th>
                        <th>Commodity</th>
                        <th>Produced</th>
                    </tr>
                </thead>
                <tbody>
                    <tr className="border-t">
                        <td>North Ridge</td>
                        <td>Banana</td>
                        <td>480 boxes</td>
                    </tr>
                    <tr className="border-t">
                        <td>East Terrace</td>
                        <td>Cacao</td>
                        <td>120 kg</td>
                    </tr>
                </tbody>
            </table>
            <Link href={home()} className="underline">
                Back to AgriScope
            </Link>
        </main>
    );
}
