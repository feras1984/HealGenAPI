export type NotificationPriority = 'low' | 'normal' | 'high' | 'urgent';

export interface NotificationAction {
    type: string;
    route?: string;
    url?: string;
    parameters?: Record<string, string | number>;
}

export interface NotificationMetadata {
    entity_type?: string;
    patient_header_id?: number;
    device_id?: number | null;
    device_code?: string | null;
    location_id?: number | null;
    location_name?: string | null;
    status_at_dispatch?: string;
    action_id?: number;
    file_id?: number;
    actor_name?: string;
    decision?: string;
    title_key?: string;
    message_key?: string;
    message_params?: Record<string, string | number>;
    idempotency_key?: string;
    [key: string]: unknown;
}

export interface NotificationItem {
    id: string;
    type: string;
    category: string;
    title: string;
    message: string;
    priority: NotificationPriority;
    action: NotificationAction | null;
    data: NotificationMetadata;
    icon: string | null;
    read_at: string | null;
    created_at: string | null;
}

export interface NotificationPaginationMeta {
    currentPage: number;
    lastPage: number;
    total: number;
    perPage: number;
    from: number | null;
    to: number | null;
}

export interface NotificationListParams {
    status?: 'all' | 'unread';
    category?: string;
    priority?: NotificationPriority;
    per_page?: number;
    page?: number;
}

export interface NotificationListResponse {
    status: boolean;
    data: NotificationItem[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
    from: number | null;
    to: number | null;
    first_page_url?: string;
    last_page_url?: string;
    next_page_url?: string | null;
    prev_page_url?: string | null;
    links?: Array<{ url: string | null; label: string; active: boolean }>;
}

export interface NotificationUnreadCountResponse {
    status: boolean;
    count: number;
}

export interface NotificationMutationResponse {
    status: boolean;
    message: string;
    notification?: NotificationItem;
}

export interface NotificationMarkAllReadResponse {
    status: boolean;
    message: string;
    affected_count: number;
}
