import { useEffect, useRef } from "react";
import { Container } from "typedi";
import NotificationService from "@/Services/NotificationService/NotificationService";
import { useAppDispatch } from "@/Redux/Store/hook";
import { setUnreadCount } from "@/Redux/Reducers/NotificationSlice/NotificationSlice";

export const useNotificationPolling = (intervalMs = 60000) => {
    const dispatch = useAppDispatch();
    const serviceRef = useRef<NotificationService>(Container.get(NotificationService));
    const isPollingRef = useRef<boolean>(false);
    const timerRef = useRef<ReturnType<typeof setInterval> | null>(null);

    const fetchUnreadCount = async () => {
        if (isPollingRef.current) {
            return;
        }

        if (typeof document !== 'undefined' && document.hidden) {
            return;
        }

        try {
            isPollingRef.current = true;
            const response = await serviceRef.current.getUnreadCount();
            if (response.data && response.data.status) {
                dispatch(setUnreadCount(response.data.count));
            }
        } catch {
            // Silently swallow polling errors to avoid disruptive UI toasts on transient disconnects
        } finally {
            isPollingRef.current = false;
        }
    };

    useEffect(() => {
        fetchUnreadCount();

        timerRef.current = setInterval(fetchUnreadCount, intervalMs);

        const handleVisibilityChange = () => {
            if (!document.hidden) {
                fetchUnreadCount();
            }
        };

        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            if (timerRef.current) {
                clearInterval(timerRef.current);
                timerRef.current = null;
            }
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        };
    }, [dispatch, intervalMs]);

    return { refreshUnreadCount: fetchUnreadCount };
};

export default useNotificationPolling;
