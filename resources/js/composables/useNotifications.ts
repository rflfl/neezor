import { ref } from 'vue';
import { useApi } from '@/composables/useApi';

export interface AppNotification {
  id: string;
  type: string;
  data: {
    title: string;
    message: string;
    url?: string;
  };
  read_at: string | null;
  created_at: string;
}

const notifications = ref<AppNotification[]>([]);
const unreadCount = ref(0);
const loaded = ref(false);

export function useNotifications() {
  const api = useApi();

  async function fetchNotifications() {
    const response = await api.get<{ data: AppNotification[]; unread_count: number }>('/notifications');
    notifications.value = response.data;
    unreadCount.value = response.unread_count;
    loaded.value = true;
  }

  async function refreshUnreadCount() {
    const response = await api.get<{ unread_count: number }>('/notifications/unread-count');
    unreadCount.value = response.unread_count;
  }

  async function markAsRead(notification: AppNotification) {
    if (notification.read_at) return;
    notification.read_at = new Date().toISOString();
    unreadCount.value = Math.max(0, unreadCount.value - 1);
    await api.post(`/notifications/${notification.id}/read`);
  }

  async function markAllAsRead() {
    notifications.value.forEach((n) => {
      n.read_at = n.read_at ?? new Date().toISOString();
    });
    unreadCount.value = 0;
    await api.post('/notifications/read-all');
  }

  return {
    notifications,
    unreadCount,
    loaded,
    fetchNotifications,
    refreshUnreadCount,
    markAsRead,
    markAllAsRead,
  };
}
