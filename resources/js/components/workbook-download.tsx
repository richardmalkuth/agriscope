import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

export default function WorkbookDownload({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    async function download() {
        setBusy(true);
        setError('');
        try {
            const response = await fetch(href, {
                headers: { Accept: 'application/json' },
            });
            if (
                !response.ok ||
                !response.headers
                    .get('content-disposition')
                    ?.includes('attachment')
            ) {
                const data = await response.json().catch(() => null);
                setError(
                    data?.message ||
                        'Workbook unavailable. Check your week and try again.',
                );
                return;
            }
            const file = await response.blob();
            const link = document.createElement('a');
            link.href = URL.createObjectURL(file);
            link.download =
                response.headers
                    .get('content-disposition')
                    ?.match(/filename="?([^";]+)/i)?.[1] ?? 'workbook.xlsx';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        } catch {
            setError('Download failed. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }
    return (
        <>
            <Button
                type="button"
                variant="outline"
                disabled={busy}
                aria-busy={busy}
                onClick={download}
            >
                {busy ? 'Preparing workbook…' : children}
            </Button>
            {error && (
                <p className="w-full text-sm text-destructive" role="alert">
                    {error}
                </p>
            )}
        </>
    );
}
