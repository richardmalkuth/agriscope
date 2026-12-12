import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
export default function Welcome() {
    const { auth } = usePage().props;
    return (
        <main className="mx-auto max-w-2xl space-y-6 px-6 py-20">
            <Head title="AgriScope" />
            <h1 className="text-4xl font-semibold">AgriScope</h1>
            <p>
                Manage agricultural operations and review weekly farm reports.
            </p>
            <div className="flex gap-3">
                {auth.user ? (
                    <Button asChild>
                        <Link href={dashboard()}>Open dashboard</Link>
                    </Button>
                ) : (
                    <>
                        <Button asChild>
                            <Link href={register()}>Create account</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={login()}>Log in</Link>
                        </Button>
                    </>
                )}
            </div>
        </main>
    );
}
