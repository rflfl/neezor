import axios from 'axios';
import { ref, type Ref } from 'vue';

export const localDateStr = (date?: Date): string => {
  const d = date ?? new Date();
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

export function useApi() {
  const client = axios.create({
    baseURL: '/api',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    withCredentials: true,
  });

  const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  if (csrfToken) {
    client.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;
  }

  const xsrfCookie = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));
  if (xsrfCookie) {
    client.defaults.headers.common['X-XSRF-TOKEN'] = decodeURIComponent(xsrfCookie.split('=')[1]);
  }

  const loading: Ref<boolean> = ref(false);
  const error: Ref<any> = ref(null);

  async function get<T = any>(url: string, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await client.get<T>(url, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  async function post<T = any>(url: string, data?: any, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await client.post<T>(url, data, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  async function put<T = any>(url: string, data?: any, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await client.put<T>(url, data, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  async function patch<T = any>(url: string, data?: any, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await client.patch<T>(url, data, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  async function del<T = any>(url: string, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await client.delete<T>(url, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  return {
    loading,
    error,
    get,
    post,
    put,
    patch,
    delete: del,
  };
}
