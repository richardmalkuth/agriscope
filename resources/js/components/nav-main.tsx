import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

type NavGroup = { title: string; icon: LucideIcon; items: NavItem[] };

export function NavMain({
    label,
    items,
}: {
    label: string;
    items: (NavItem | NavGroup)[];
}) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) =>
                    'items' in item ? (
                        <NavSubmenu key={item.title} group={item} />
                    ) : (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentOrParentUrl(item.href)}
                                tooltip={{ children: item.title }}
                            >
                                <Link href={item.href} prefetch>
                                    {item.icon && <item.icon />}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    ),
                )}
            </SidebarMenu>
        </SidebarGroup>
    );
}

function NavSubmenu({ group }: { group: NavGroup }) {
    const { isCurrentOrParentUrl, isCurrentUrl } = useCurrentUrl();
    const { state, isMobile, setOpen, setOpenMobile } = useSidebar();
    const [open, setSubmenuOpen] = useState<boolean | null>(null);
    const activeItem = [...group.items]
        .reverse()
        .find((item) => isCurrentOrParentUrl(item.href));
    const collapsed = state === 'collapsed' && !isMobile;
    return (
        <Collapsible
            asChild
            open={!collapsed && (open ?? Boolean(activeItem))}
            onOpenChange={(nextOpen) => {
                if (collapsed) {
                    setOpen(true);
                }
                setSubmenuOpen(nextOpen);
            }}
        >
            <SidebarMenuItem className="group/submenu">
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                        isActive={Boolean(activeItem)}
                        tooltip={group.title}
                    >
                        <group.icon />
                        <span>{group.title}</span>
                        <ChevronRight className="ml-auto transition-transform group-data-[state=open]/submenu:rotate-90" />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent asChild>
                    <SidebarMenuSub>
                        {group.items.map((item) => (
                            <SidebarMenuSubItem key={item.title}>
                                <SidebarMenuSubButton
                                    asChild
                                    isActive={item === activeItem}
                                    className="h-auto min-h-7 py-1 [&>span:last-child]:overflow-visible"
                                >
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            isCurrentUrl(item.href)
                                                ? 'page'
                                                : undefined
                                        }
                                        onSuccess={() => setOpenMobile(false)}
                                    >
                                        {item.icon && <item.icon />}
                                        <span className="whitespace-normal">
                                            {item.title}
                                        </span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        ))}
                    </SidebarMenuSub>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}
