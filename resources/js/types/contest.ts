import type { PaginationMeta } from '@/types/job';

export interface ContestCategoryRef {
    id: number;
    name: string;
    slug: string;
}

export interface ContestSkillRef {
    id: number;
    name: string;
    slug: string;
}

export interface ContestCardItem {
    id: number;
    contest_number: string;
    title: string;
    slug: string;
    excerpt: string;
    prize_cents: number;
    currency: string;
    min_bidcoins: number;
    is_guaranteed: boolean;
    is_featured: boolean;
    status: 'open' | 'judging' | 'awarded' | 'closed' | 'cancelled';
    status_label: string;
    bids_count: number;
    total_bidcoins_staked: number;
    highest_bidcoins: number;
    is_accepting_bids: boolean;
    category: ContestCategoryRef;
    subcategory: ContestCategoryRef | null;
    skills: ContestSkillRef[];
    buyer: {
        id: number;
        name: string;
        username: string | null;
        country_code: string | null;
    };
    buyer_email?: string;
    winner: {
        id: number;
        name: string;
        username: string | null;
    } | null;
    moderation_note?: string | null;
    ends_at: string;
    awarded_at: string | null;
    created_at: string | null;
}

export interface ContestBidItem {
    id: number;
    contest_id: number;
    bidcoins_spent: number;
    boost_count: number;
    bid_share_percent: number;
    proposed_price_cents: number | null;
    delivery_days: number;
    pitch: string;
    deliverable_highlights: string | null;
    portfolio_url: string | null;
    application_score: number;
    buyer_rating: number | null;
    buyer_note: string | null;
    status: 'submitted' | 'shortlisted' | 'winner' | 'declined' | 'withdrawn' | 'disqualified';
    status_label: string;
    bid_rank: number | null;
    application_rank: number | null;
    is_top_bid: boolean;
    is_top_application: boolean;
    awarded_at: string | null;
    created_at: string | null;
    seller: {
        id: number;
        name: string;
        username: string | null;
        avatar: string | null;
        country_code: string | null;
        is_online: boolean;
        level: string;
        is_pro_verified: boolean;
        rating_avg: number | null;
        reviews_count: number;
        completed_orders_count: number;
    };
}

export interface BidcoinPack {
    key: string;
    label: string;
    bidcoins: number;
    bonus_bidcoins: number;
    total_bidcoins?: number;
    price_cents: number;
    badge: string | null;
}

export interface BidcoinTransactionItem {
    id: number;
    delta: number;
    balance_after: number;
    type: string;
    amount_cents: number | null;
    description: string;
    created_at: string | null;
    user?: {
        id: number;
        name: string;
        username: string | null;
        email: string;
    };
    actor?: {
        id: number;
        name: string;
        username: string | null;
    } | null;
}

export interface ContestRulesConfig {
    contests_enabled: boolean;
    default_min_bidcoins: number;
    min_prize_cents: number;
    max_prize_cents: number;
    default_duration_days: number;
    max_duration_days: number;
    contest_commission_percent: number;
    refund_bidcoins_on_cancel: boolean;
    refund_percent_on_withdraw: number;
    welcome_bidcoins_grant: number;
}

export type ContestPagination = PaginationMeta;

export function contestStatusClass(status: string): string {
    switch (status) {
        case 'open':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
        case 'judging':
            return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400';
        case 'awarded':
            return 'border-indigo-500/30 bg-indigo-500/10 text-indigo-700 dark:text-indigo-400';
        case 'cancelled':
            return 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-400';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}

export function bidStatusClass(status: string): string {
    switch (status) {
        case 'winner':
            return 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300';
        case 'shortlisted':
            return 'border-indigo-500/35 bg-indigo-500/10 text-indigo-700 dark:text-indigo-300';
        case 'submitted':
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
        case 'disqualified':
        case 'declined':
            return 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-400';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}
