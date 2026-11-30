import React from "react";
import { Box, Skeleton, Stack } from "@mui/material";

export const NotificationLoadingState: React.FC = () => {
    return (
        <Stack spacing={2} className="p-4">
            {[1, 2, 3, 4, 5].map((key) => (
                <Box
                    key={key}
                    className="flex items-start gap-3 p-3 rounded-lg border border-transparent"
                    sx={{
                        bgcolor: (theme) =>
                            theme.palette.mode === 'dark'
                                ? 'rgba(255, 255, 255, 0.03)'
                                : 'rgba(0, 0, 0, 0.02)',
                    }}
                >
                    <Skeleton variant="circular" width={36} height={36} />
                    <Box className="grow">
                        <Box className="flex justify-between items-center mb-1">
                            <Skeleton variant="text" width="60%" height={20} />
                            <Skeleton variant="text" width="20%" height={16} />
                        </Box>
                        <Skeleton variant="text" width="90%" height={16} />
                        <Skeleton variant="text" width="40%" height={14} className="mt-1" />
                    </Box>
                </Box>
            ))}
        </Stack>
    );
};

export default NotificationLoadingState;
