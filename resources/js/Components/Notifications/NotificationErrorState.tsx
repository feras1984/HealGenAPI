import React from "react";
import { Box, Typography, Button } from "@mui/material";
import ErrorOutlineIcon from "@mui/icons-material/ErrorOutline";
import RefreshIcon from "@mui/icons-material/Refresh";
import { useTranslation } from "react-i18next";

interface NotificationErrorStateProps {
    message?: string;
    onRetry: () => void;
}

export const NotificationErrorState: React.FC<NotificationErrorStateProps> = ({
    message,
    onRetry,
}) => {
    const { t } = useTranslation();

    return (
        <Box className="flex flex-col items-center justify-center p-8 text-center" sx={{ minHeight: 260 }}>
            <Box
                className="w-14 h-14 rounded-full flex items-center justify-center mb-3 text-red-500"
                sx={{
                    bgcolor: (theme) =>
                        theme.palette.mode === 'dark'
                            ? 'rgba(239, 68, 68, 0.14)'
                            : 'rgba(239, 68, 68, 0.08)',
                }}
            >
                <ErrorOutlineIcon sx={{ fontSize: 32 }} />
            </Box>
            <Typography variant="subtitle1" fontWeight={600} color="text.primary">
                {t('notifications.errorTitle') || 'Something went wrong'}
            </Typography>
            <Typography variant="body2" color="text.secondary" className="max-w-xs mt-1 mb-4">
                {message || t('notifications.loadError') || 'Unable to load notifications.'}
            </Typography>
            <Button
                variant="outlined"
                size="small"
                startIcon={<RefreshIcon />}
                onClick={onRetry}
                sx={{ textTransform: 'none' }}
            >
                {t('notifications.retry') || 'Retry'}
            </Button>
        </Box>
    );
};

export default NotificationErrorState;
