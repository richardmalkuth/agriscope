import { router, usePage } from '@inertiajs/react';
import { Building2, ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenuButton, useSidebar } from '@/components/ui/sidebar';
import { activate } from '@/routes/organizations';

export function OrganizationSwitcher() {
    const { options, activeId } = usePage().props.organizationSwitcher;
    const { setOpenMobile } = useSidebar();
    if (!options.length) return null;

    const active = options.find((organization) => organization.id === activeId);
    const name = active?.name ?? 'Select an organization';
    const label = (
        <>
            <Building2 aria-hidden="true" />
            <span className="min-w-0 flex-1 group-data-[collapsible=icon]:sr-only">
                <span className="block text-xs text-muted-foreground">
                    Organization
                </span>
                <span className="block truncate">{name}</span>
            </span>
        </>
    );

    if (options.length === 1 && active) {
        return (
            <SidebarMenuButton asChild size="lg" tooltip={name}>
                <div>{label}</div>
            </SidebarMenuButton>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <SidebarMenuButton size="lg" tooltip={name}>
                    {label}
                    <ChevronsUpDown
                        aria-hidden="true"
                        className="group-data-[collapsible=icon]:hidden"
                    />
                </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                className="max-h-72 overflow-y-auto"
            >
                <DropdownMenuRadioGroup
                    aria-label="Organization"
                    value={activeId?.toString() ?? ''}
                    onValueChange={(id) => {
                        if (Number(id) !== activeId) {
                            router.visit(activate(Number(id)), {
                                onSuccess: () => setOpenMobile(false),
                            });
                        }
                    }}
                >
                    {options.map((organization) => (
                        <DropdownMenuRadioItem
                            key={organization.id}
                            value={String(organization.id)}
                        >
                            {organization.name}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
