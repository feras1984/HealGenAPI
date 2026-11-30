import { createSlice, PayloadAction } from "@reduxjs/toolkit";
import { RootState } from "@/Redux/Store/store";
import {
    NotificationItem,
    NotificationPaginationMeta,
} from "@/models/Notification/Notification";

export interface NotificationState {
    isOpen: boolean;
    unreadCount: number;
    items: NotificationItem[];
    statusFilter: 'all' | 'unread';
    pagination: NotificationPaginationMeta;
    loading: boolean;
    loadingMore: boolean;
    mutatingIds: Record<string, boolean>;
    error: string | null;
}

const initialPagination: NotificationPaginationMeta = {
    currentPage: 1,
    lastPage: 1,
    total: 0,
    perPage: 20,
    from: null,
    to: null,
};

const initialState: NotificationState = {
    isOpen: false,
    unreadCount: 0,
    items: [],
    statusFilter: 'all',
    pagination: initialPagination,
    loading: false,
    loadingMore: false,
    mutatingIds: {},
    error: null,
};

const NotificationSlice = createSlice({
    name: 'notifications',
    initialState,
    reducers: {
        setDrawerOpen: (state, action: PayloadAction<boolean>) => {
            state.isOpen = action.payload;
        },
        toggleDrawer: (state) => {
            state.isOpen = !state.isOpen;
        },
        setUnreadCount: (state, action: PayloadAction<number>) => {
            state.unreadCount = Math.max(0, action.payload);
        },
        incrementUnreadCount: (state) => {
            state.unreadCount += 1;
        },
        decrementUnreadCount: (state) => {
            state.unreadCount = Math.max(0, state.unreadCount - 1);
        },
        setStatusFilter: (state, action: PayloadAction<'all' | 'unread'>) => {
            state.statusFilter = action.payload;
        },
        setNotifications: (
            state,
            action: PayloadAction<{ items: NotificationItem[]; pagination: NotificationPaginationMeta }>
        ) => {
            state.items = action.payload.items;
            state.pagination = action.payload.pagination;
            state.error = null;
        },
        appendNotifications: (
            state,
            action: PayloadAction<{ items: NotificationItem[]; pagination: NotificationPaginationMeta }>
        ) => {
            const existingIds = new Set(state.items.map(item => item.id));
            const newItems = action.payload.items.filter(item => !existingIds.has(item.id));
            state.items = [...state.items, ...newItems];
            state.pagination = action.payload.pagination;
            state.error = null;
        },
        updateNotificationItem: (state, action: PayloadAction<NotificationItem>) => {
            const index = state.items.findIndex(item => item.id === action.payload.id);
            if (index !== -1) {
                const wasUnread = state.items[index].read_at === null;
                const isNowRead = action.payload.read_at !== null;

                state.items[index] = action.payload;

                if (wasUnread && isNowRead) {
                    state.unreadCount = Math.max(0, state.unreadCount - 1);
                } else if (!wasUnread && !isNowRead) {
                    state.unreadCount += 1;
                }
            }
        },
        markAllReadInState: (state) => {
            const now = new Date().toISOString();
            state.items = state.items.map(item => ({
                ...item,
                read_at: item.read_at ?? now,
            }));
            state.unreadCount = 0;
        },
        removeNotificationItem: (state, action: PayloadAction<string>) => {
            const target = state.items.find(item => item.id === action.payload);
            if (target && target.read_at === null) {
                state.unreadCount = Math.max(0, state.unreadCount - 1);
            }
            state.items = state.items.filter(item => item.id !== action.payload);
            state.pagination.total = Math.max(0, state.pagination.total - 1);
        },
        setLoading: (state, action: PayloadAction<boolean>) => {
            state.loading = action.payload;
        },
        setLoadingMore: (state, action: PayloadAction<boolean>) => {
            state.loadingMore = action.payload;
        },
        setMutatingId: (state, action: PayloadAction<{ id: string; mutating: boolean }>) => {
            if (action.payload.mutating) {
                state.mutatingIds[action.payload.id] = true;
            } else {
                delete state.mutatingIds[action.payload.id];
            }
        },
        setError: (state, action: PayloadAction<string | null>) => {
            state.error = action.payload;
        },
    },
});

export const {
    setDrawerOpen,
    toggleDrawer,
    setUnreadCount,
    incrementUnreadCount,
    decrementUnreadCount,
    setStatusFilter,
    setNotifications,
    appendNotifications,
    updateNotificationItem,
    markAllReadInState,
    removeNotificationItem,
    setLoading,
    setLoadingMore,
    setMutatingId,
    setError,
} = NotificationSlice.actions;

export const selectNotificationState = (state: RootState) => state.notifications;
export const selectIsDrawerOpen = (state: RootState) => state.notifications.isOpen;
export const selectUnreadCount = (state: RootState) => state.notifications.unreadCount;
export const selectNotificationItems = (state: RootState) => state.notifications.items;
export const selectStatusFilter = (state: RootState) => state.notifications.statusFilter;
export const selectPagination = (state: RootState) => state.notifications.pagination;
export const selectIsLoading = (state: RootState) => state.notifications.loading;
export const selectIsLoadingMore = (state: RootState) => state.notifications.loadingMore;
export const selectMutatingIds = (state: RootState) => state.notifications.mutatingIds;
export const selectNotificationError = (state: RootState) => state.notifications.error;

export default NotificationSlice.reducer;
