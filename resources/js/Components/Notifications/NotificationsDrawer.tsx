import React, { useEffect, useCallback, useRef } from "react";
import {
    Drawer,
    Box,
    Typography,
    IconButton,
    Button,
    ButtonGroup,
    Stack,
    CircularProgress,
    Tooltip,
} from "@mui/material";
import CloseIcon from "@mui/icons-material/Close";
import DoneAllIcon from "@mui/icons-material/DoneAll";
import RefreshIcon from "@mui/icons-material/Refresh";
import { Container } from "typedi";
import { useTranslation } from "react-i18next";
import { usePage } from "@inertiajs/react";
import NotificationService from "@/Services/NotificationService/NotificationService";
import { useAppDispatch, useAppSelector } from "@/Redux/Store/hook";
import {
    selectIsDrawerOpen,
    selectUnreadCount,
    selectNotificationItems,
    selectStatusFilter,
    selectPagination,
    selectIsLoading,
    selectIsLoadingMore,
    selectMutatingIds,
    selectNotificationError,
    setDrawerOpen,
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
    setUnreadCount,
} from "@/Redux/Reducers/NotificationSlice/NotificationSlice";
import NotificationItem from "@/Components/Notifications/NotificationItem";
import NotificationEmptyState from "@/Components/Notifications/NotificationEmptyState";
import NotificationLoadingState from "@/Components/Notifications/NotificationLoadingState";
import NotificationErrorState from "@/Components/Notifications/NotificationErrorState";

export const NotificationsDrawer: React.FC = () => {
    const { t, i18n } = useTranslation();
    const dispatch = useAppDispatch();
    const pageProps = usePage()?.props as any;
    const serviceRef = useRef<NotificationService>(Container.get(NotificationService));

    const isOpen = useAppSelector(selectIsDrawerOpen);
    const unreadCount = useAppSelector(selectUnreadCount);
    const items = useAppSelector(selectNotificationItems);
    const statusFilter = useAppSelector(selectStatusFilter);
    const pagination = useAppSelector(selectPagination);
    const loading = useAppSelector(selectIsLoading);
    const loadingMore = useAppSelector(selectIsLoadingMore);
    const mutatingIds = useAppSelector(selectMutatingIds);
    const error = useAppSelector(selectNotificationError);
    const dark = useAppSelector((state) => state.theme.dark);
    const direction = useAppSelector((state) => state.languages.direction);
    const currentReduxLang = useAppSelector((state) => state.languages.language);

    const isRtl =
        pageProps?.lang === 'ar' ||
        direction === 'rtl' ||
        currentReduxLang === 'ar' ||
        (i18n?.language && i18n.language.startsWith('ar')) ||
        (typeof window !== 'undefined' && (
            window.location.pathname.startsWith('/ar/') ||
            window.location.pathname === '/ar' ||
            document.documentElement.dir === 'rtl' ||
            document.documentElement.lang === 'ar'
        ));
    const activeLang: 'en' | 'ar' = isRtl ? 'ar' : 'en';

    const isMarkingAllRef = useRef<boolean>(false);

    const fetchNotifications = useCallback(async (filter: 'all' | 'unread') => {
        dispatch(setLoading(true));
        dispatch(setError(null));

        try {
            const response = await serviceRef.current.getNotifications({
                status: filter,
                per_page: 20,
                page: 1,
            });

            if (response.data && response.data.status) {
                dispatch(
                    setNotifications({
                        items: response.data.data,
                        pagination: {
                            currentPage: response.data.current_page,
                            lastPage: response.data.last_page,
                            total: response.data.total,
                            perPage: response.data.per_page,
                            from: response.data.from,
                            to: response.data.to,
                        },
                    })
                );
            }
        } catch (err: any) {
            dispatch(
                setError(
                    err?.response?.data?.message ||
                    t('notifications.loadError') ||
                    'Failed to load notifications.'
                )
            );
        } finally {
            dispatch(setLoading(false));
        }
    }, [dispatch, t]);

    const handleLoadMore = async () => {
        if (loadingMore || pagination.currentPage >= pagination.lastPage) {
            return;
        }

        dispatch(setLoadingMore(true));
        const nextPage = pagination.currentPage + 1;

        try {
            const response = await serviceRef.current.getNotifications({
                status: statusFilter,
                per_page: 20,
                page: nextPage,
            });

            if (response.data && response.data.status) {
                dispatch(
                    appendNotifications({
                        items: response.data.data,
                        pagination: {
                            currentPage: response.data.current_page,
                            lastPage: response.data.last_page,
                            total: response.data.total,
                            perPage: response.data.per_page,
                            from: response.data.from,
                            to: response.data.to,
                        },
                    })
                );
            }
        } catch {
            // Preserve existing items if loading next page fails
        } finally {
            dispatch(setLoadingMore(false));
        }
    };

    useEffect(() => {
        if (isOpen) {
            fetchNotifications(statusFilter);
            serviceRef.current.getUnreadCount().then((res) => {
                if (res.data?.status) {
                    dispatch(setUnreadCount(res.data.count));
                }
            }).catch(() => {});
        }
    }, [isOpen, statusFilter, fetchNotifications, dispatch]);

    const handleFilterChange = (newFilter: 'all' | 'unread') => {
        if (newFilter !== statusFilter) {
            dispatch(setStatusFilter(newFilter));
        }
    };

    const handleClose = () => {
        dispatch(setDrawerOpen(false));
    };

    const handleMarkAsRead = async (id: string) => {
        if (mutatingIds[id]) return;

        dispatch(setMutatingId({ id, mutating: true }));
        try {
            const res = await serviceRef.current.markAsRead(id);
            if (res.data?.status && res.data.notification) {
                dispatch(updateNotificationItem(res.data.notification));
            }
        } catch {
            // Keep existing item state on failure
        } finally {
            dispatch(setMutatingId({ id, mutating: false }));
        }
    };

    const handleMarkAsUnread = async (id: string) => {
        if (mutatingIds[id]) return;

        dispatch(setMutatingId({ id, mutating: true }));
        try {
            const res = await serviceRef.current.markAsUnread(id);
            if (res.data?.status && res.data.notification) {
                dispatch(updateNotificationItem(res.data.notification));
            }
        } catch {
            // Keep existing item state on failure
        } finally {
            dispatch(setMutatingId({ id, mutating: false }));
        }
    };

    const handleDismiss = async (id: string) => {
        if (mutatingIds[id]) return;

        dispatch(setMutatingId({ id, mutating: true }));
        try {
            const res = await serviceRef.current.dismissNotification(id);
            if (res.data?.status) {
                dispatch(removeNotificationItem(id));
            }
        } catch {
            // Keep existing item state on failure
        } finally {
            dispatch(setMutatingId({ id, mutating: false }));
        }
    };

    const handleMarkAllAsRead = async () => {
        if (isMarkingAllRef.current || unreadCount === 0) return;

        isMarkingAllRef.current = true;
        try {
            const res = await serviceRef.current.markAllAsRead();
            if (res.data?.status) {
                dispatch(markAllReadInState());
            }
        } catch {
            // Keep state on failure
        } finally {
            isMarkingAllRef.current = false;
        }
    };

    const displayedItems = statusFilter === 'unread'
        ? items.filter((item) => item.read_at === null)
        : items;

    const drawerAnchor = isRtl ? 'left' : 'right';

    return (
        <Drawer
            anchor={drawerAnchor}
            open={isOpen}
            onClose={handleClose}
            sx={{
                zIndex: 1400,
                '& .MuiDrawer-paper': {
                    width: { xs: '100vw', sm: 420 },
                    maxWidth: '100vw',
                    bgcolor: dark ? '#0E261E' : '#ffffff',
                    color: 'text.primary',
                    direction: isRtl ? 'rtl' : 'ltr',
                    boxShadow: dark
                        ? '-4px 0 24px rgba(0, 0, 0, 0.55)'
                        : '-4px 0 24px rgba(0, 0, 0, 0.12)',
                },
            }}
        >
            <Box className="flex flex-col h-full" dir={isRtl ? 'rtl' : 'ltr'}>
                {/* Drawer Header */}
                <Box
                    className="p-4 pb-3 flex items-center justify-between shrink-0"
                    sx={{
                        borderBottom: '1px solid',
                        borderColor: dark ? 'rgba(16, 185, 129, 0.2)' : 'rgba(0, 0, 0, 0.08)',
                    }}
                >
                    <Box className="flex items-center gap-2">
                        <Typography variant="h6" fontWeight={700} color="text.primary">
                            {t('notifications.title') || t('header.notifications') || 'Notifications'}
                        </Typography>
                        {unreadCount > 0 && (
                            <Box
                                component="span"
                                className="px-2 py-0.5 text-xs font-bold rounded-full"
                                sx={{
                                    bgcolor: 'error.main',
                                    color: 'error.contrastText',
                                }}
                            >
                                {unreadCount > 99 ? '99+' : unreadCount}
                            </Box>
                        )}
                    </Box>

                    <Box className="flex items-center gap-1">
                        <Tooltip title={t('notifications.refresh') || 'Refresh'} arrow>
                            <IconButton
                                size="small"
                                onClick={() => fetchNotifications(statusFilter)}
                                disabled={loading}
                                aria-label={t('notifications.refresh') || 'Refresh notifications'}
                            >
                                <RefreshIcon fontSize="small" />
                            </IconButton>
                        </Tooltip>

                        <Tooltip title={t('notifications.markAllRead') || 'Mark all as read'} arrow>
                            <span>
                                <IconButton
                                    size="small"
                                    onClick={handleMarkAllAsRead}
                                    disabled={unreadCount === 0 || loading}
                                    aria-label={t('notifications.markAllRead') || 'Mark all notifications as read'}
                                    color={unreadCount > 0 ? 'primary' : 'default'}
                                >
                                    <DoneAllIcon fontSize="small" />
                                </IconButton>
                            </span>
                        </Tooltip>

                        <IconButton
                            size="small"
                            onClick={handleClose}
                            aria-label={t('common.close') || 'Close'}
                        >
                            <CloseIcon fontSize="small" />
                        </IconButton>
                    </Box>
                </Box>

                {/* Filter Tabs */}
                <Box
                    className="px-4 py-2.5 shrink-0"
                    sx={{
                        borderBottom: '1px solid',
                        borderColor: dark ? 'rgba(16, 185, 129, 0.14)' : 'rgba(0, 0, 0, 0.06)',
                    }}
                >
                    <ButtonGroup size="small" variant="outlined" className="w-full">
                        <Button
                            className="w-1/2"
                            variant={statusFilter === 'all' ? 'contained' : 'outlined'}
                            onClick={() => handleFilterChange('all')}
                            sx={{ textTransform: 'none', fontWeight: 600 }}
                        >
                            {t('notifications.filterAll', { count: pagination.total }) || `All (${pagination.total})`}
                        </Button>
                        <Button
                            className="w-1/2"
                            variant={statusFilter === 'unread' ? 'contained' : 'outlined'}
                            onClick={() => handleFilterChange('unread')}
                            sx={{ textTransform: 'none', fontWeight: 600 }}
                        >
                            {t('notifications.filterUnread', { count: unreadCount }) || `Unread (${unreadCount})`}
                        </Button>
                    </ButtonGroup>
                </Box>

                {/* Drawer Body */}
                <Box className="grow overflow-y-auto p-3">
                    {loading ? (
                        <NotificationLoadingState />
                    ) : error ? (
                        <NotificationErrorState
                            message={error}
                            onRetry={() => fetchNotifications(statusFilter)}
                        />
                    ) : displayedItems.length === 0 ? (
                        <NotificationEmptyState statusFilter={statusFilter} />
                    ) : (
                        <Stack spacing={1.5}>
                            {displayedItems.map((notification) => (
                                <NotificationItem
                                    key={notification.id}
                                    notification={notification}
                                    activeLang={activeLang}
                                    isRtl={isRtl}
                                    isMutating={Boolean(mutatingIds[notification.id])}
                                    onMarkAsRead={handleMarkAsRead}
                                    onMarkAsUnread={handleMarkAsUnread}
                                    onDismiss={handleDismiss}
                                    onCloseDrawer={handleClose}
                                />
                            ))}

                            {pagination.currentPage < pagination.lastPage && (
                                <Box className="pt-2 pb-4 text-center">
                                    <Button
                                        variant="outlined"
                                        size="small"
                                        onClick={handleLoadMore}
                                        disabled={loadingMore}
                                        sx={{ textTransform: 'none', px: 3 }}
                                    >
                                        {loadingMore ? (
                                            <CircularProgress size={18} sx={{ mr: 1 }} />
                                        ) : null}
                                        {loadingMore
                                            ? (t('common.loading') || 'Loading...')
                                            : (t('notifications.loadMore') || 'Load more')}
                                    </Button>
                                </Box>
                            )}
                        </Stack>
                    )}
                </Box>
            </Box>
        </Drawer>
    );
};

export default NotificationsDrawer;
