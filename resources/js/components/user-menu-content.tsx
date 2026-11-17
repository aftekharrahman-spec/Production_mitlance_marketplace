import { Badge } from '@/components/ui/badge';
import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useAuth } from '@/hooks/use-auth';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { LayoutGrid, LogOut, Settings, ShieldCheck } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();
    const { hasRole } = useAuth();

    const roleLabel = hasRole('super_admin')
        ? 'Super Admin'
        : hasRole('admin')
          ? 'Admin'
          : hasRole('support')
            ? 'Support'
            : user.active_mode === 'seller'
              ? 'Seller'
              : 'Buyer';

    const homeUrl = hasRole('super_admin', 'admin') ? route('admin.dashboard') : hasRole('support') ? route('support.dashboard') : route('dashboard');

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
                <div className="flex items-center justify-between px-2 pb-1.5">
                    {user.username && <span className="text-muted-foreground text-xs">@{user.username}</span>}
                    <Badge variant="secondary" className="ms-auto text-[10px] font-semibold">
                        {roleLabel}
                    </Badge>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={homeUrl} prefetch onClick={cleanup}>
                        {user.is_staff ? <ShieldCheck className="me-2" /> : <LayoutGrid className="me-2" />}
                        Dashboard
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} prefetch onClick={cleanup}>
                        <Settings className="me-2" />
                        Settings
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="block w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="me-2" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
