import { createContext, useContext, useEffect, useState } from 'react';
import axios from 'axios';
import api from '../lib/api';

const AuthContext = createContext({
  user: null,
  token: null,
  activeOrmawa: null,
  isLoading: true,
  login: async () => ({ success: false, message: '' }),
  register: async () => ({ success: false, message: '' }),
  logout: async () => {},
});

function readStoredUser() {
  try {
    const raw = localStorage.getItem('bantukoor_user');
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function AuthProvider({ children }) {
  const [token, setToken] = useState(() => localStorage.getItem('bantukoor_token'));
  const [user, setUser] = useState(() => readStoredUser());
  const [isLoading, setIsLoading] = useState(() =>
    Boolean(localStorage.getItem('bantukoor_token')),
  );

  const activeOrmawa = user?.ormawa || null;

  useEffect(() => {
    const storedToken = localStorage.getItem('bantukoor_token');
    if (!storedToken) {
      return undefined;
    }

    let cancelled = false;

    api
      .get('/auth/me')
      .then((res) => {
        if (cancelled) return;
        const profile = res.data?.data;
        if (profile) {
          setUser(profile);
          localStorage.setItem('bantukoor_user', JSON.stringify(profile));
        }
      })
      .catch(() => {
        if (cancelled) return;
        localStorage.removeItem('bantukoor_token');
        localStorage.removeItem('bantukoor_user');
        setToken(null);
        setUser(null);
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const login = async (email, password) => {
    try {
      const res = await api.post('/auth/login', { email, password });
      const { data, message } = res.data || {};

      if (data?.token) {
        setToken(data.token);
        setUser(data.user);
        localStorage.setItem('bantukoor_token', data.token);
        localStorage.setItem('bantukoor_user', JSON.stringify(data.user));
        return {
          success: true,
          message: message || 'Login berhasil',
          data,
        };
      }

      return {
        success: false,
        message: message || 'Respon server tidak menyertakan token.',
      };
    } catch (error) {
      let errorMsg = 'Gagal terhubung ke server Laravel.';
      let errorDetails;
      if (axios.isAxiosError(error) && error.response) {
        errorMsg =
          error.response.data?.message ||
          error.response.data?.error ||
          errorMsg;
        errorDetails = error.response.data?.errors;
      }
      return {
        success: false,
        message: errorMsg,
        errors: errorDetails,
      };
    }
  };

  const register = async (payload) => {
    try {
      const res = await api.post('/auth/register', payload);
      const { data, message } = res.data || {};

      if (data?.token) {
        setToken(data.token);
        setUser(data.user);
        localStorage.setItem('bantukoor_token', data.token);
        localStorage.setItem('bantukoor_user', JSON.stringify(data.user));
      }

      return {
        success: true,
        message: message || 'Pendaftaran akun berhasil',
        data,
      };
    } catch (error) {
      let errorMsg = 'Pendaftaran gagal diproses.';
      let errorDetails;
      if (axios.isAxiosError(error) && error.response) {
        errorMsg =
          error.response.data?.message ||
          error.response.data?.error ||
          errorMsg;
        errorDetails = error.response.data?.errors;
      }
      return {
        success: false,
        message: errorMsg,
        errors: errorDetails,
      };
    }
  };

  const logout = async () => {
    try {
      if (token) {
        await api.post('/auth/logout');
      }
    } catch {
      // Tetap bersihkan sesi lokal jika request logout gagal
    } finally {
      setToken(null);
      setUser(null);
      localStorage.removeItem('bantukoor_token');
      localStorage.removeItem('bantukoor_user');
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        token,
        activeOrmawa,
        isLoading,
        login,
        register,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  return useContext(AuthContext);
}
