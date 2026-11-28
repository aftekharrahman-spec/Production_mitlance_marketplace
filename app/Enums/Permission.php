<?php

namespace App\Enums;

enum Permission: string
{
    // Panel access
    case AccessAdmin = 'admin.access';
    case AccessSupport = 'support.access';

    // Users
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case UsersImpersonate = 'users.impersonate';
    case KycReview = 'kyc.review';

    // Marketplace moderation
    case GigsModerate = 'gigs.moderate';
    case JobsModerate = 'jobs.moderate';
    case ContestsView = 'contests.view';
    case ContestsModerate = 'contests.moderate';
    case BidcoinsManage = 'bidcoins.manage';
    case CategoriesManage = 'categories.manage';

    // Finance
    case FinanceView = 'finance.view';
    case FinanceManage = 'finance.manage';
    case WithdrawalsApprove = 'withdrawals.approve';

    // Trust & support
    case DisputesMediate = 'disputes.mediate';
    case DisputesResolve = 'disputes.resolve';
    case TicketsManage = 'tickets.manage';

    // Platform
    case ContentManage = 'content.manage';
    case CommunicationsManage = 'communications.manage';
    case SettingsManage = 'settings.manage';
    case StaffManage = 'staff.manage';
    case AuditView = 'audit.view';
}
