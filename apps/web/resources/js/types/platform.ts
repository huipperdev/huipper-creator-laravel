export interface SemanticTokens {
    primary: string;
    on_primary: string;
    primary_hover: string;
    primary_pressed: string;
    primary_subtle: string;
    focus: string;
    link: string;
    surface: string;
    surface_elevated: string;
    text_primary: string;
    text_muted: string;
    border: string;
    success: string;
    warning: string;
    error: string;
}

export interface BrandingConfig {
    version: number;
    app_name: string;
    default_page_title: string;
    meta_description: string;
    primary_hex: string;
    logo_light_url: string | null;
    logo_dark_url: string | null;
    square_mark_url: string | null;
    favicon_url: string | null;
    social_share_image_url: string | null;
    support_email: string;
    support_url: string;
    footer_text: string;
    light_tokens: SemanticTokens;
    dark_tokens: SemanticTokens;
    contrast_report?: {
        wcag_aa_passed: boolean;
        light_on_primary_ratio: number;
        light_surface_boundary_ratio: number;
        dark_on_primary_ratio: number;
        dark_surface_boundary_ratio: number;
        light_link_ratio: number;
        dark_link_ratio: number;
    };
}

export interface SessionUser {
    public_id: string;
    display_name: string;
    username: string;
    email: string;
    email_verified: boolean;
    primary_role: 'fan' | 'creator';
    is_staff_admin: boolean;
    is_owner_admin: boolean;
    staff_capabilities: string[];
    account_state: 'unverified' | 'active' | 'restricted' | 'suspended' | 'deletion_requested' | 'deleted';
    creator_review_state: 'not_applied' | 'draft' | 'submitted' | 'changes_requested' | 'approved' | 'rejected';
    restrictions: string[];
    mfa_enabled: boolean;
    step_up_active: boolean;
    theme_preference: 'system' | 'light' | 'dark';
    locale: string;
    presence_visible: boolean;
}

export interface SharedPageProps {
    requestId: string;
    branding: BrandingConfig;
    auth: {
        user: SessionUser | null;
    };
    flash: {
        success?: string | null;
        error?: string | null;
        warning?: string | null;
        handoff?: Record<string, unknown> | null;
        mfaSetup?: {
            secret: string;
            provisioning_uri: string;
            recovery_codes: string[];
        } | null;
    };
    seo: {
        noindex: boolean;
        canonicalUrl: string;
    };
    realtime?: {
        key: string;
        host: string;
        port: number;
        scheme: string;
    };
    [key: string]: unknown;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    next_page_url: string | null;
    prev_page_url: string | null;
}
