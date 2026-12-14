import { Form } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    invite,
    revoke,
    publish,
    withdraw,
    removeMember,
} from '@/routes/customers/portal';

export type PortalAccessProps = {
    canManageMembers: boolean;
    portalSites: {
        id: number;
        name: string;
        code: string;
        type: { name: string };
        grower: { name: string };
    }[];
    publishedSites: number[];
    portalMembers: {
        id: number;
        email: string;
        name: string;
        role: string;
        site_ids: number[];
    }[];
    portalInvitations: { id: number; email: string; role: string }[];
};

export default function CustomerPortalAccess({
    target,
    canManageMembers,
    portalSites,
    publishedSites,
    portalMembers,
    portalInvitations,
}: PortalAccessProps & { target: [number, number] }) {
    return (
        <section className="space-y-4">
            {canManageMembers && (
                <>
                    <Heading variant="small" title="Customer portal access" />
                    {portalMembers.length ? (
                        <ul>
                            {portalMembers.map((m) => (
                                <li
                                    key={m.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-1"
                                >
                                    <span>
                                        {m.name} ({m.email}) · {m.role}
                                        <small className="block text-muted-foreground">
                                            {[
                                                'Customer',
                                                'Customer Administrator',
                                            ].includes(m.role)
                                                ? 'All eligible published sites'
                                                : portalSites
                                                      .filter((site) =>
                                                          m.site_ids.includes(
                                                              site.id,
                                                          ),
                                                      )
                                                      .map(
                                                          (site) =>
                                                              site.name +
                                                              ' (' +
                                                              site.code +
                                                              ')',
                                                      )
                                                      .join(', ') ||
                                                  'No eligible sites'}
                                        </small>
                                    </span>
                                    <Form
                                        {...removeMember.form([
                                            ...target,
                                            m.id,
                                        ])}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                Remove access
                                            </Button>
                                        )}
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>No portal members yet.</p>
                    )}
                    <Form
                        {...invite.form(target)}
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="grid gap-2"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Label htmlFor="portal-email">
                                    Invite by email
                                </Label>
                                <Input
                                    id="portal-email"
                                    name="email"
                                    type="email"
                                    required
                                    maxLength={255}
                                />
                                <InputError message={errors.email} />
                                <input
                                    type="hidden"
                                    name="role"
                                    value="Customer"
                                />
                                <Button className="w-fit" disabled={processing}>
                                    Send invitation
                                </Button>
                            </>
                        )}
                    </Form>
                    {portalInvitations.length > 0 && (
                        <div>
                            <h3 className="font-medium">Pending invitations</h3>
                            <ul>
                                {portalInvitations.map((i) => (
                                    <li
                                        key={i.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-1"
                                    >
                                        {i.email} · {i.role}
                                        <Form
                                            {...revoke.form([...target, i.id])}
                                        >
                                            {({ processing }) => (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Revoke invitation
                                                </Button>
                                            )}
                                        </Form>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </>
            )}
            <Heading
                variant="small"
                title="Published Operational Sites"
                description="Publish a site's name and code to this customer’s authorized portal members."
            />
            {portalSites.length ? (
                <ul>
                    {portalSites.map((s) => {
                        const published = publishedSites.includes(s.id);
                        return (
                            <li
                                key={s.id}
                                className="flex items-center justify-between gap-2 py-1"
                            >
                                {s.name} ({s.code}) · {s.type.name} ·{' '}
                                {s.grower.name}
                                <Form
                                    {...(published ? withdraw : publish).form([
                                        ...target,
                                        s.id,
                                    ])}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            {published ? 'Withdraw' : 'Publish'}
                                        </Button>
                                    )}
                                </Form>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p>No eligible sites.</p>
            )}
        </section>
    );
}
