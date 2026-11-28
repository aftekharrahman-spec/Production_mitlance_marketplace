<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Support = 'support';
    case Seller = 'seller';
    case Buyer = 'buyer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Support => 'Support Agent',
            self::Seller => 'Seller',
            self::Buyer => 'Buyer',
        };
    }

    public function isStaff(): bool
    {
        return in_array($this, self::staff(), true);
    }

    /**
     * @return list<self>
     */
    public static function staff(): array
    {
        return [self::SuperAdmin, self::Admin, self::Support];
    }

    /**
     * Permissions granted to this role. Super Admin bypasses all checks via Gate::before,
     * but is still granted every permission explicitly for UI/introspection consistency.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::Admin => [
                Permission::AccessAdmin,
                Permission::AccessSupport,
                Permission::UsersView,
                Permission::UsersManage,
                Permission::KycReview,
                Permission::GigsModerate,
                Permission::JobsModerate,
                Permission::ContestsView,
                Permission::ContestsModerate,
                Permission::CategoriesManage,
                Permission::FinanceView,
                Permission::WithdrawalsApprove,
                Permission::DisputesResolve,
                Permission::TicketsManage,
                Permission::ContentManage,
                Permission::CommunicationsManage,
                Permission::AuditView,
            ],
            self::Support => [
                Permission::AccessSupport,
                Permission::UsersView,
                Permission::ContestsView,
                Permission::TicketsManage,
                Permission::DisputesMediate,
            ],
            self::Seller, self::Buyer => [],
        };
    }
}
