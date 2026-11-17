export type GigStatusValue = 'draft' | 'pending_review' | 'active' | 'requires_modification' | 'paused' | 'rejected';
export type PackageTier = 'basic' | 'standard' | 'premium';
export type RequirementType = 'free_text' | 'multiple_choice' | 'file' | 'url';
export type ExtraType = 'extra_fast_delivery' | 'additional_revision' | 'source_files' | 'commercial_use' | 'custom';

export type MetadataOption = {
    id: number;
    label: string;
};

export type MetadataAttribute = {
    id: number;
    name: string;
    selection_type: 'single' | 'multi';
    is_required: boolean;
    min_selections: number;
    max_selections: number;
    options: MetadataOption[];
};

export type PackageFeatureTemplate = {
    key: string;
    label: string;
    value_type: 'boolean' | 'integer';
    max_value: number | null;
};

export type TaxonomySubcategory = {
    id: number;
    name: string;
    slug: string;
    service_type_required: boolean;
    service_types: { id: number; name: string }[];
    metadata_attributes: MetadataAttribute[];
    package_features: PackageFeatureTemplate[];
};

export type TaxonomyCategory = {
    id: number;
    name: string;
    slug: string;
    subcategories: TaxonomySubcategory[];
};

export type GigPackageData = {
    name: string;
    description: string;
    delivery_days: number;
    revisions: number | null;
    price_dollars: number;
    features: Record<string, boolean | number>;
    is_active?: boolean;
};

export type GigExtraData = {
    id?: number;
    type: ExtraType;
    package_tier: PackageTier | null;
    title: string;
    description: string;
    price_dollars: number;
    extra_days: number;
    is_enabled: boolean;
};

export type GigFaqData = {
    question: string;
    answer: string;
};

export type GigRequirementData = {
    question: string;
    type: RequirementType;
    options: string[];
    allow_multiple: boolean;
    is_required: boolean;
};

export type GigMediaData = {
    id: number;
    type: 'image' | 'video' | 'pdf';
    url: string;
    thumbnail_url: string | null;
    original_name: string;
    size_bytes: number;
    width: number | null;
    height: number | null;
    duration_seconds: number | null;
    sort_order: number;
};

export type GigWizardData = {
    id: number;
    title: string;
    slug: string;
    status: GigStatusValue;
    status_label: string;
    rejection_reason: string | null;
    category_id: number | null;
    subcategory_id: number | null;
    service_type_id: number | null;
    metadata: Record<number, number[]>;
    tags: string[];
    has_three_packages: boolean;
    packages: Partial<Record<PackageTier, GigPackageData>>;
    extras: GigExtraData[];
    description_html: string;
    faqs: GigFaqData[];
    requirements: GigRequirementData[];
    media: GigMediaData[];
    originality_declared: boolean;
    current_step: number;
    completed_steps: number[];
};

export type VerificationChecklist = {
    email_verified: boolean;
    phone_verified: boolean;
    phone_number: string | null;
    kyc_status: 'none' | 'pending' | 'approved' | 'rejected';
    kyc_rejection_reason: string | null;
    tax_completed: boolean;
    payout_added: boolean;
    rules: {
        require_email: boolean;
        require_phone: boolean;
        require_kyc: boolean;
        require_tax: boolean;
        auto_approve_trusted_sellers: boolean;
    };
    can_publish: boolean;
};
