import React from "react";
import { IconButton, Badge, Tooltip } from "@mui/material";
import NotificationsIcon from "@mui/icons-material/Notifications";
import { useTranslation } from "react-i18next";
import { useAppDispatch, useAppSelector } from "@/Redux/Store/hook";
import {
    toggleDrawer,
    selectUnreadCount,
    selectIsDrawerOpen,
} from "@/Redux/Reducers/NotificationSlice/NotificationSlice";

interface NotificationBellProps {
    className?: string;
}

export const NotificationBell: React.FC<NotificationBellProps> = ({ className }) => {
    const { t } = useTranslation();
    const dispatch = useAppDispatch();
    const unreadCount = useAppSelector(selectUnreadCount);
    const isOpen = useAppSelector(selectIsDrawerOpen);

    const handleClick = () => {
        dispatch(toggleDrawer());
    };

    const displayCount = unreadCount > 99 ? '99+' : unreadCount;
    const tooltipText = unreadCount > 0
        ? (t('notifications.bellTooltipUnread', { count: unreadCount }) || `Notifications (${unreadCount} unread)`)
        : (t('notifications.bellTooltip') || t('header.notifications') || 'Notifications');

    return (
        <Tooltip title={tooltipText} arrow>
            <IconButton
                onClick={handleClick}
                aria-label={tooltipText}
                aria-expanded={isOpen}
                aria-haspopup="dialog"
                className={className}
                sx={{
                    color: isOpen ? 'primary.main' : 'inherit',
                    transition: 'color 0.2s',
                }}
            >
                <Badge
                    badgeContent={displayCount}
                    color="error"
                    invisible={unreadCount === 0}
                    max={99}
                    sx={{
                        '& .MuiBadge-badge': {
                            fontSize: '0.7rem',
                            height: 18,
                            minWidth: 18,
                            padding: '0 4px',
                            fontWeight: 700,
                        },
                    }}
                >
                    <NotificationsIcon />
                </Badge>
            </IconButton>
        </Tooltip>
    );
};

export default NotificationBell;
