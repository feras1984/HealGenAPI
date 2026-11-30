import "reflect-metadata";
import { Service } from "typedi";
import axios, { AxiosResponse } from "axios";
import {
    NotificationListParams,
    NotificationListResponse,
    NotificationUnreadCountResponse,
    NotificationMutationResponse,
    NotificationMarkAllReadResponse,
} from "@/models/Notification/Notification";

@Service()
class NotificationService {
    /**
     * Retrieve paginated notifications belonging to the authenticated user.
     */
    getNotifications(params: NotificationListParams = {}): Promise<AxiosResponse<NotificationListResponse>> {
        return axios.get<NotificationListResponse>('/notifications', { params });
    }

    /**
     * Retrieve the fast unread notification count.
     */
    getUnreadCount(): Promise<AxiosResponse<NotificationUnreadCountResponse>> {
        return axios.get<NotificationUnreadCountResponse>('/notifications/unread-count');
    }

    /**
     * Mark an individual notification as read.
     */
    markAsRead(id: string): Promise<AxiosResponse<NotificationMutationResponse>> {
        return axios.patch<NotificationMutationResponse>(`/notifications/${encodeURIComponent(id)}/read`);
    }

    /**
     * Mark an individual notification as unread.
     */
    markAsUnread(id: string): Promise<AxiosResponse<NotificationMutationResponse>> {
        return axios.patch<NotificationMutationResponse>(`/notifications/${encodeURIComponent(id)}/unread`);
    }

    /**
     * Mark all unread notifications of the authenticated user as read.
     */
    markAllAsRead(): Promise<AxiosResponse<NotificationMarkAllReadResponse>> {
        return axios.post<NotificationMarkAllReadResponse>('/notifications/mark-all-read');
    }

    /**
     * Dismiss / delete an individual notification.
     */
    dismissNotification(id: string): Promise<AxiosResponse<{ status: boolean; message: string }>> {
        return axios.delete<{ status: boolean; message: string }>(`/notifications/${encodeURIComponent(id)}`);
    }
}

export default NotificationService;
