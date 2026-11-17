export interface SupportTicketSummary {
    id: number;
    ticket_number: string;
    subject: string;
    category: string;
    category_label: string;
    priority: string;
    priority_label: string;
    status: string;
    status_label: string;
    sla_status: 'on_track' | 'at_risk' | 'breached' | 'met' | string;
    first_response_due_at: string | null;
    first_responded_at: string | null;
    resolution_due_at: string | null;
    resolved_at: string | null;
    sla_breached_at: string | null;
    last_reply_at: string | null;
    created_at: string | null;
    customer: {
        id: number;
        name: string;
        username: string | null;
        email: string;
    };
    assigned_agent: {
        id: number;
        name: string;
    } | null;
    related_order: {
        id: number;
        order_number: string;
    } | null;
    related_contract: {
        id: number;
        contract_number: string;
    } | null;
}

export interface SupportTicketReplyItem {
    id: number;
    author_id: number;
    author_name: string;
    author_avatar: string | null;
    author_role: string;
    is_internal_note: boolean;
    is_mine: boolean;
    body: string;
    attachments: {
        original_name: string;
        size_bytes: number;
        mime_type: string;
        download_url: string;
    }[];
    created_at: string | null;
}

export interface CannedReplyItem {
    id: number;
    title: string;
    shortcut: string;
    category: string;
    body: string;
    is_active: boolean;
}

export interface SupportChatSummary {
    id: number;
    chat_number: string;
    status: 'waiting' | 'active' | 'closed' | string;
    status_label: string;
    subject: string;
    page_context: string | null;
    last_message_preview: string;
    last_message_at: string | null;
    customer: {
        id: number;
        name: string;
        username: string | null;
        email: string;
        is_online: boolean;
    };
    assigned_agent: {
        id: number;
        name: string;
    } | null;
}

export interface SupportChatMessageItem {
    id: number;
    support_chat_id: number;
    sender_id: number;
    sender_name: string;
    sender_role: 'user' | 'agent' | 'system' | string;
    is_mine: boolean;
    body: string;
    read_at: string | null;
    created_at: string | null;
}

export interface KbCategoryItem {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon?: string;
    audience: 'all' | 'buyer' | 'seller' | string;
    sort_order?: number;
    is_active?: boolean;
    published_count?: number;
    articles_count?: number;
}

export interface KbArticleSummary {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    is_featured: boolean;
    views_count: number;
    helpful_yes: number;
    published_at: string | null;
    category: {
        name: string;
        slug: string;
        audience: string;
    };
}
