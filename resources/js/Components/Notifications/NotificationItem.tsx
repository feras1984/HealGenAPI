import React from "react";
import {
    Box,
    Typography,
    IconButton,
    Tooltip,
    CircularProgress,
    alpha,
} from "@mui/material";
import MarkEmailReadIcon from "@mui/icons-material/MarkEmailRead";
import MarkEmailUnreadIcon from "@mui/icons-material/MarkEmailUnread";
import DeleteOutlineIcon from "@mui/icons-material/DeleteOutline";
import ScienceIcon from "@mui/icons-material/Science";
import FactCheckIcon from "@mui/icons-material/FactCheck";
import CheckCircleOutlineIcon from "@mui/icons-material/CheckCircleOutline";
import WarningAmberIcon from "@mui/icons-material/WarningAmber";
import NotificationsIcon from "@mui/icons-material/Notifications";
import ArrowForwardIosIcon from "@mui/icons-material/ArrowForwardIos";
import { useTranslation } from "react-i18next";
import { NotificationItem as NotificationItemModel } from "@/models/Notification/Notification";
import NotificationPriorityBadge from "@/Components/Notifications/NotificationPriorityBadge";
import {
    executeNotificationNavigation,
    isDedicatedReviewAction,
    resolveNotificationUrl,
} from "@/Components/Notifications/NotificationActionRegistry";

interface NotificationItemProps {
    notification: NotificationItemModel;
    activeLang: 'en' | 'ar';
    isRtl: boolean;
    isMutating?: boolean;
    onMarkAsRead: (id: string) => void;
    onMarkAsUnread: (id: string) => void;
    onDismiss: (id: string) => void;
    onCloseDrawer?: () => void;
}

const getCategoryIcon = (category: string) => {
    switch (category.toLowerCase()) {
        case 'tests':
            return <ScienceIcon fontSize="small" />;
        case 'reviews':
            return <FactCheckIcon fontSize="small" />;
        case 'decisions':
            return <CheckCircleOutlineIcon fontSize="small" />;
        case 'system':
            return <WarningAmberIcon fontSize="small" />;
        default:
            return <NotificationsIcon fontSize="small" />;
    }
};

export const NotificationItem: React.FC<NotificationItemProps> = ({
    notification,
    activeLang,
    isRtl,
    isMutating = false,
    onMarkAsRead,
    onMarkAsUnread,
    onDismiss,
    onCloseDrawer,
}) => {
    const { t } = useTranslation();
    const isUnread = notification.read_at === null;
    const resolvedUrl = resolveNotificationUrl(notification.action, activeLang, notification.id);
    const hasNavAction = Boolean(resolvedUrl);

    const resolveLocalizedText = (
        key: string | undefined,
        params: Record<string, string | number> | undefined,
        fallback: string
    ): string => {
        if (!key) {
            return fallback;
        }
        const translated = t(key, {
            ...(params || {}),
            defaultValue: fallback,
        });
        return typeof translated === 'string' && translated !== key ? translated : fallback;
    };

    const displayTitle = resolveLocalizedText(
        notification.data?.title_key,
        notification.data?.message_params,
        notification.title
    );

    const displayMessage = resolveLocalizedText(
        notification.data?.message_key,
        notification.data?.message_params,
        notification.message
    );

    const formatNotificationTime = (dateStr: string | null): string => {
        if (!dateStr) return '';
        try {
            const date = new Date(dateStr);
            const now = new Date();
            const diffSeconds = Math.floor((now.getTime() - date.getTime()) / 1000);

            if (diffSeconds < 60) return t('notifications.time.justNow') || 'Just now';
            const diffMinutes = Math.floor(diffSeconds / 60);
            if (diffMinutes < 60) {
                return t('notifications.time.minutesAgo', { count: diffMinutes }) || `${diffMinutes}m ago`;
            }
            const diffHours = Math.floor(diffMinutes / 60);
            if (diffHours < 24) {
                return t('notifications.time.hoursAgo', { count: diffHours }) || `${diffHours}h ago`;
            }
            const diffDays = Math.floor(diffHours / 24);
            if (diffDays === 1) return t('notifications.time.yesterday') || 'Yesterday';
            if (diffDays < 7) {
                return t('notifications.time.daysAgo', { count: diffDays }) || `${diffDays}d ago`;
            }

            return date.toLocaleDateString(activeLang === 'ar' ? 'ar' : undefined, {
                month: 'short',
                day: 'numeric',
            });
        } catch {
            return '';
        }
    };

    const handleRowClick = () => {
        if (isMutating || !hasNavAction) return;

        // Dedicated review pages mark read atomically on the server when opened;
        // for any other whitelisted destination, mark read client-side first.
        if (isUnread && !isDedicatedReviewAction(notification.action)) {
            onMarkAsRead(notification.id);
        }

        executeNotificationNavigation(notification.action, activeLang, notification.id, onCloseDrawer);
    };

    const categoryLabel =
        t(`notifications.categories.${notification.category.toLowerCase()}`, {
            defaultValue: notification.category,
        }) || notification.category;

    return (
        <Box
            component="div"
            role={hasNavAction ? 'button' : undefined}
            tabIndex={hasNavAction ? 0 : undefined}
            onClick={hasNavAction ? handleRowClick : undefined}
            onKeyDown={(e) => {
                if (hasNavAction && (e.key === 'Enter' || e.key === ' ')) {
                    e.preventDefault();
                    handleRowClick();
                }
            }}
            dir={isRtl ? 'rtl' : 'ltr'}
            className={`group relative flex items-start gap-3 p-3.5 rounded-lg border transition-all duration-150 ${
                hasNavAction ? 'cursor-pointer' : ''
            }`}
            sx={{
                textAlign: isRtl ? 'right' : 'left',
                bgcolor: (theme) => {
                    if (isUnread) {
                        return alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.14 : 0.06);
                    }
                    return 'transparent';
                },
                borderColor: (theme) => {
                    if (isUnread) {
                        return alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.35 : 0.2);
                    }
                    return theme.palette.mode === 'dark'
                        ? 'rgba(255, 255, 255, 0.08)'
                        : 'rgba(0, 0, 0, 0.08)';
                },
                '&:hover': {
                    bgcolor: (theme) => {
                        if (isUnread) {
                            return alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.22 : 0.1);
                        }
                        return theme.palette.mode === 'dark'
                            ? 'rgba(255, 255, 255, 0.04)'
                            : 'rgba(0, 0, 0, 0.03)';
                    },
                },
                opacity: isMutating ? 0.6 : 1,
            }}
        >
            {/* Category Icon */}
            <Box
                className="w-8 h-8 rounded-full flex items-center justify-center shrink-0 mt-0.5"
                sx={{
                    bgcolor: (theme) =>
                        isUnread
                            ? alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.24 : 0.12)
                            : theme.palette.mode === 'dark'
                                ? 'rgba(255, 255, 255, 0.06)'
                                : 'rgba(0, 0, 0, 0.05)',
                    color: isUnread ? 'primary.main' : 'text.secondary',
                }}
            >
                {getCategoryIcon(notification.category)}
            </Box>

            {/* Notification Body */}
            <Box className="grow min-w-0">
                <Box className="flex items-center justify-between gap-1 mb-0.5">
                    <Box className="flex items-center gap-1.5 min-w-0">
                        {isUnread && (
                            <Box
                                className="w-2 h-2 rounded-full shrink-0"
                                sx={{ bgcolor: 'primary.main' }}
                            />
                        )}
                        <Typography
                            variant="subtitle2"
                            fontWeight={isUnread ? 700 : 500}
                            color="text.primary"
                            className="truncate"
                        >
                            {displayTitle}
                        </Typography>
                    </Box>
                    <Typography
                        variant="caption"
                        color="text.secondary"
                        className="shrink-0 text-[11px]"
                    >
                        {formatNotificationTime(notification.created_at)}
                    </Typography>
                </Box>

                <Typography
                    variant="body2"
                    className="text-xs leading-relaxed line-clamp-2 break-words"
                    sx={{
                        color: (theme) =>
                            isUnread ? theme.palette.text.primary : theme.palette.text.secondary,
                    }}
                >
                    {displayMessage}
                </Typography>

                {/* Footer: Priority, Category & Quick Actions */}
                <Box
                    className="flex items-center justify-between mt-2 pt-1.5"
                    sx={{
                        borderTop: '1px dashed',
                        borderColor: (theme) =>
                            theme.palette.mode === 'dark'
                                ? 'rgba(255, 255, 255, 0.1)'
                                : 'rgba(0, 0, 0, 0.08)',
                    }}
                >
                    <Box className="flex items-center gap-1.5">
                        <NotificationPriorityBadge priority={notification.priority} />
                        <Typography
                            variant="caption"
                            color="text.secondary"
                            className="text-[10px] uppercase tracking-wider"
                        >
                            {categoryLabel}
                        </Typography>
                    </Box>

                    <Box
                        className="flex items-center gap-1"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {isMutating ? (
                            <CircularProgress size={16} sx={{ m: 0.5 }} />
                        ) : (
                            <>
                                {isUnread ? (
                                    <Tooltip title={t('notifications.markAsRead') || 'Mark as read'} arrow>
                                        <IconButton
                                            size="small"
                                            onClick={() => onMarkAsRead(notification.id)}
                                            aria-label={t('notifications.markAsRead') || 'Mark as read'}
                                            sx={{ p: 0.5 }}
                                        >
                                            <MarkEmailReadIcon sx={{ fontSize: 16 }} />
                                        </IconButton>
                                    </Tooltip>
                                ) : (
                                    <Tooltip title={t('notifications.markAsUnread') || 'Mark as unread'} arrow>
                                        <IconButton
                                            size="small"
                                            onClick={() => onMarkAsUnread(notification.id)}
                                            aria-label={t('notifications.markAsUnread') || 'Mark as unread'}
                                            sx={{ p: 0.5 }}
                                        >
                                            <MarkEmailUnreadIcon sx={{ fontSize: 16 }} />
                                        </IconButton>
                                    </Tooltip>
                                )}

                                <Tooltip title={t('notifications.dismiss') || 'Dismiss notification'} arrow>
                                    <IconButton
                                        size="small"
                                        onClick={() => onDismiss(notification.id)}
                                        aria-label={t('notifications.dismiss') || 'Dismiss notification'}
                                        sx={{ p: 0.5, '&:hover': { color: 'error.main' } }}
                                    >
                                        <DeleteOutlineIcon sx={{ fontSize: 16 }} />
                                    </IconButton>
                                </Tooltip>

                                {hasNavAction && (
                                    <Tooltip title={t('notifications.openReview') || 'Open test review'} arrow>
                                        <IconButton
                                            size="small"
                                            onClick={handleRowClick}
                                            aria-label={t('notifications.openReview') || 'Open test review'}
                                            sx={{ p: 0.5 }}
                                        >
                                            <ArrowForwardIosIcon
                                                sx={{
                                                    fontSize: 12,
                                                    transform: isRtl ? 'rotate(180deg)' : 'none',
                                                }}
                                            />
                                        </IconButton>
                                    </Tooltip>
                                )}
                            </>
                        )}
                    </Box>
                </Box>
            </Box>
        </Box>
    );
};

export default NotificationItem;
