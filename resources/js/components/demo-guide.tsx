import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

export const roleDescriptions: Record<string, string> = {
    Encoder:
        'Download a sample workbook in Production or Inspections. Upload it unchanged, review the totals and confirm to save.',
    Manager:
        'Compare estimated and actual boxes, review inspection scores and follow up on farm issues.',
    Customer:
        'View published inspection summaries for your assigned fictional customer. Start with a completed reporting week.',
};

export function DemoGuide({ organizationId }: { organizationId: number }) {
    const user = usePage().props.auth.user;
    const role = String(user.demo_role);
    const key = ['agriscope-guide', organizationId, user.id, role].join('-');
    const [hidden, setHidden] = useState(() => {
        try {
            return localStorage.getItem(key) === 'done';
        } catch {
            return false;
        }
    });
    if (hidden || !Object.hasOwn(roleDescriptions, role)) return null;
    return (
        <aside className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-600/30 bg-emerald-500/5 p-5">
            <div className="max-w-xl">
                <h2 className="font-semibold">Getting started as {role}</h2>
                <p className="mt-1 text-sm">{roleDescriptions[role]}</p>
            </div>
            <Button
                variant="outline"
                onClick={() => {
                    setHidden(true);
                    try {
                        localStorage.setItem(key, 'done');
                    } catch {
                        /* Storage is optional. */
                    }
                }}
            >
                Dismiss
            </Button>
        </aside>
    );
}
