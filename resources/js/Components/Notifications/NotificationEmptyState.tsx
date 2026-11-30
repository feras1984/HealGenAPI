import React from "react";
import { Box, Typography } from "@mui/material";
import NotificationsNoneIcon from "@mui/icons-material/NotificationsNone";
import DoneAllIcon from "@mui/icons-material/DoneAll";
import { useTranslation } from "react-i18next";

interface NotificationEmptyStateProps {
    statusFilter: 'all' | 'unread';
}

export const NotificationEmptyState: React.FC<NotificationEmptyStateProps> = ({ statusFilter }) => {
    const { t } = useTranslation();
    const isUnread = statusFilter === 'unread';

    return (
        <Box
            className="flex flex-col items-center justify-center p-8 text-center"
            sx={{ minHeight: 280 }}
        >
            <Box
                className="w-16 h-16 rounded-full flex items-center justify-center mb-4"
                sx={{
                    bgcolor: (theme) =>
                        theme.palette.mode === 'dark'
                            ? 'rgba(255, 255, 255, 0.06)'
                            : 'rgba(0, 0, 0, 0.04)',
                    color: 'text.secondary',
                }}
            >
                {isUnread ? (
                    <DoneAllIcon sx={{ fontSize: 32 }} />
                ) : (
                    <NotificationsNoneIcon sx={{ fontSize: 32 }} />
                )}
            </Box>
            <Typography variant="subtitle1" fontWeight={600} color="text.primary">
                {isUnread
                    ? (t('notifications.emptyUnreadTitle') || 'You are all caught up!')
                    : (t('notifications.emptyAllTitle') || 'No notifications yet')}
            </Typography>
            <Typography variant="body2" color="text.secondary" className="max-w-xs mt-1">
                {isUnread
                    ? (t('notifications.emptyUnreadDesc') || 'There are no unread notifications right now.')
                    : (t('notifications.emptyAllDesc') || 'When test imports, reviews, or decisions occur, they will appear here.')}
            </Typography>
        </Box>
    );
};

export default NotificationEmptyState;
