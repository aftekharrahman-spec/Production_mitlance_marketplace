import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

/**
 * Typed access to the authenticated user plus role/permission helpers.
 * NOTE: these checks are for UI only — every action is authorised again server-side.
 */
export function useAuth() {
    const { auth } = usePage<SharedData>().props;

    const can = useCallback((permission: string) => auth.roles.includes('super_admin') || auth.permissions.includes(permission), [auth]);

    const hasRole = useCallback((...roles: SharedData['auth']['roles']) => roles.some((r) => auth.roles.includes(r)), [auth]);

    return { user: auth.user, roles: auth.roles, permissions: auth.permissions, can, hasRole };
}
