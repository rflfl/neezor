import { ref } from 'vue';

export const localDateStr = (date?: Date): string => {
  const d = date ?? new Date();
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

export function useApi() {
  const loading = ref(false);
  const error = ref<any>(null);

  async function get<T = any>(url: string): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await window.axios.get(url);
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
      const response = await window.axios.post(url, data, config);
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
      const response = await window.axios.put(url, data, config);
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
      const response = await window.axios.patch(url, data, config);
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
      const response = await window.axios.delete(url, config);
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