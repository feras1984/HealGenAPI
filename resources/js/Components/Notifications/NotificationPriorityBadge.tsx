import React from "react";
import { Chip } from "@mui/material";
import { useTranslation } from "react-i18next";
import { NotificationPriority } from "@/models/Notification/Notification";

interface NotificationPriorityBadgeProps {
    priority: NotificationPriority;
}

export const NotificationPriorityBadge: React.FC<NotificationPriorityBadgeProps> = ({ priority }) => {
    const { t } = useTranslation();

    if (priority === 'normal') {
        return null;
    }

    const getPriorityConfig = () => {
        switch (priority) {
            case 'urgent':
                return {
                    label: t('notifications.priority.urgent') || 'Urgent',
                    color: 'error' as const,
                    variant: 'filled' as const,
                };
            case 'high':
                return {
                    label: t('notifications.priority.high') || 'High',
                    color: 'warning' as const,
                    variant: 'outlined' as const,
                };
            case 'low':
                return {
                    label: t('notifications.priority.low') || 'Low',
                    color: 'default' as const,
                    variant: 'outlined' as const,
                };
            default:
                return null;
        }
    };

    const config = getPriorityConfig();
    if (!config) {
        return null;
    }

    return (
        <Chip
            size="small"
            label={config.label}
            color={config.color}
            variant={config.variant}
            sx={{
                height: 18,
                fontSize: '0.675rem',
                fontWeight: 600,
                textTransform: 'uppercase',
                letterSpacing: '0.04em',
                px: 0.5,
            }}
        />
    );
};

export default NotificationPriorityBadge;
