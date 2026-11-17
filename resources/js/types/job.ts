import type { ReviewItem } from '@/components/reviews/review-components';

export interface JobCategoryRef {
    id: number;
    name: string;
    slug: string;
}

export interface JobSkillRef {
    id: number;
    name: string;
    slug: string;
}

export interface JobCardItem {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    contract_type: 'fixed' | 'hourly';
    contract_type_label: string;
    budget_min_cents: number | null;
    budget_max_cents: number;
    duration_label: string;
    experience_label: string;
    visibility: 'public' | 'invite_only';
    visibility_label: string;
    connects_cost: number;
    proposals_count: number;
    status: 'open' | 'in_review' | 'hired' | 'closed' | 'expired';
    status_label: string;
    category: JobCategoryRef;
    subcategory: JobCategoryRef | null;
    skills: JobSkillRef[];
    buyer: {
        name: string;
        username: string | null;
        country_code: string | null;
    };
    published_at: string | null;
}

export interface ProposedMilestoneInput {
    title: string;
    amount_cents: number;
    due_days: number | null;
}

export interface FileAttachmentRef {
    original_name: string;
    size_bytes: number;
    download_url: string;
}

export interface ProposalSummary {
    id: number;
    cover_letter: string;
    bid_amount_cents: number;
    estimated_days: number | null;
    proposed_milestones: ProposedMilestoneInput[];
    connects_spent: number;
    status: 'submitted' | 'shortlisted' | 'interviewing' | 'hired' | 'declined' | 'withdrawn';
    status_label: string;
    buyer_note: string | null;
    contract_id: number | null;
    attachments: FileAttachmentRef[];
    created_at: string | null;
}

export interface JobDetail extends JobCardItem {
    description: string;
    attachments: FileAttachmentRef[];
    is_owner: boolean;
    can_submit_proposal: boolean;
    viewer_connects_balance: number;
    viewer_proposal: ProposalSummary | null;
    invite_only_badge: boolean;
}

export interface ContractSummary {
    id: number;
    contract_number: string;
    title: string;
    contract_type: 'fixed' | 'hourly';
    contract_type_label: string;
    status: 'active' | 'paused' | 'completed' | 'ended';
    status_label: string;
    agreed_amount_cents: number;
    weekly_hour_limit: number | null;
    is_buyer: boolean;
    counterparty: {
        id: number;
        name: string;
        username: string | null;
        avatar: string;
    };
    milestones_count: number;
    approved_milestones_count: number;
    started_at: string | null;
}

export interface ContractMilestoneItem {
    id: number;
    title: string;
    description: string | null;
    amount_cents: number;
    total_cents: number;
    seller_net_cents: number;
    due_date: string | null;
    status: 'draft' | 'funded' | 'submitted' | 'revision_requested' | 'approved' | 'refunded';
    status_label: string;
    submission_note: string | null;
    revision_note: string | null;
    submissions: FileAttachmentRef[];
    can_fund: boolean;
    can_submit: boolean;
    can_approve: boolean;
    can_request_revision: boolean;
    can_refund: boolean;
    can_dispute?: boolean;
}

export type TimesheetEntry = {
    date: string;
    minutes: number;
    memo: string;
};

export interface ContractTimesheetItem {
    id: number;
    week_start: string;
    week_end: string;
    entries: TimesheetEntry[];
    total_minutes: number;
    hourly_rate_cents: number;
    subtotal_cents: number;
    total_cents: number;
    seller_net_cents: number;
    status: 'draft' | 'submitted' | 'approved' | 'paid' | 'disputed';
    status_label: string;
    review_note: string | null;
    can_approve_pay: boolean;
}

export interface ContractWorkspace {
    id: number;
    contract_number: string;
    title: string;
    description: string | null;
    contract_type: 'fixed' | 'hourly';
    contract_type_label: string;
    agreed_amount_cents: number;
    weekly_hour_limit: number | null;
    status: 'active' | 'paused' | 'completed' | 'ended' | 'disputed';
    status_label: string;
    role: 'buyer' | 'seller' | 'staff';
    buyer: {
        id: number;
        name: string;
        username: string | null;
        avatar: string;
    };
    seller: {
        id: number;
        name: string;
        username: string | null;
        avatar: string;
    };
    totals: {
        escrow_held_cents: number;
        released_cents: number;
    };
    milestones: ContractMilestoneItem[];
    timesheets: ContractTimesheetItem[];
    dispute?: { id: number; dispute_number: string; status: string; status_label: string } | null;
    reviews?: ReviewItem[];
    abilities: {
        can_add_milestone: boolean;
        can_log_timesheet: boolean;
        can_end_contract: boolean;
        can_review?: boolean;
    };
}

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    total: number;
    prev_url: string | null;
    next_url: string | null;
}

export function formatMoneyCents(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', {
        minimumFractionDigits: cents % 100 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    })}`;
}

export function formatJobBudget(job: Pick<JobCardItem, 'contract_type' | 'budget_min_cents' | 'budget_max_cents'>): string {
    const suffix = job.contract_type === 'hourly' ? '/hr' : '';
    if (job.budget_min_cents && job.budget_min_cents !== job.budget_max_cents) {
        return `${formatMoneyCents(job.budget_min_cents)}–${formatMoneyCents(job.budget_max_cents)}${suffix}`;
    }

    return `${formatMoneyCents(job.budget_max_cents)}${suffix}`;
}
