import axios from 'axios';
import { clearQueryCache, invalidateQueryCache } from './queryCache';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  timeout: 30000,
});

api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('bantukoor_token');
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error),
);

api.interceptors.response.use(
  (response) => {
    const method = (response.config?.method || 'get').toLowerCase();
    if (['post', 'put', 'patch', 'delete'].includes(method)) {
      const url = response.config?.url || '';
      if (url.startsWith('/auth/logout') || url.startsWith('/auth/login')) {
        clearQueryCache();
      } else if (!url.includes('simulate-bot') && !url.includes('run-reminders')) {
        invalidateQueryCache();
      }
    }
    return response;
  },
  (error) => {
    if (error.response?.status === 401) {
      clearQueryCache();
      localStorage.removeItem('bantukoor_token');
      localStorage.removeItem('bantukoor_user_snapshot');
      localStorage.removeItem('bantukoor_user');
      if (
        typeof window !== 'undefined' &&
        window.location.pathname !== '/login' &&
        !window.location.pathname.startsWith('/jobdesk/')
      ) {
        window.location.href = '/login';
      }
    }
    return Promise.reject(error);
  },
);

export default api;
export { api };

