import { createContext, useContext, useEffect, useState } from 'react';
import axios from 'axios';
import api from '../lib/api';
import { cachedGet, clearQueryCache } from '../lib/queryCache';

const TOKEN_KEY = 'bantukoor_token';
const USER_SNAPSHOT_KEY = 'bantukoor_user_snapshot';
const LEGACY_USER_KEY = 'bantukoor_user';

const AuthContext = createContext({
  user: null,
  token: null,
  activeOrmawa: null,
  isLoading: false,
  login: async () => ({ success: false, message: '' }),
  register: async () => ({ success: false, message: '' }),
  updateUser: () => {},
  logout: async () => {},
});

function readUserSnapshot() {
  try {
    const raw =
      localStorage.getItem(USER_SNAPSHOT_KEY) ||
      localStorage.getItem(LEGACY_USER_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    if (parsed && !localStorage.getItem(USER_SNAPSHOT_KEY)) {
      localStorage.setItem(USER_SNAPSHOT_KEY, raw);
    }
    return parsed;
  } catch {
    return null;
  }
}

function writeUserSnapshot(profile) {
  if (profile) {
    const serialized = JSON.stringify(profile);
    localStorage.setItem(USER_SNAPSHOT_KEY, serialized);
    localStorage.setItem(LEGACY_USER_KEY, serialized);
  } else {
    localStorage.removeItem(USER_SNAPSHOT_KEY);
    localStorage.removeItem(LEGACY_USER_KEY);
  }
}

function clearSessionStorage() {
  clearQueryCache();
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(USER_SNAPSHOT_KEY);
  localStorage.removeItem(LEGACY_USER_KEY);
}

export function AuthProvider({ children }) {
  const [token, setToken] = useState(() => localStorage.getItem(TOKEN_KEY));
  const [user, setUser] = useState(() => readUserSnapshot());
  const [isLoading, setIsLoading] = useState(() =>
    Boolean(localStorage.getItem(TOKEN_KEY) && !readUserSnapshot()),
  );

  const activeOrmawa = user?.ormawa || null;

  useEffect(() => {
    const storedToken = localStorage.getItem(TOKEN_KEY);
    if (!storedToken) {
      return undefined;
    }

    let cancelled = false;

    // Revalidasi diam-diam di latar belakang agar UI langsung tampil dari cache snapshot
    cachedGet('/auth/me', { ttlMs: 15000 })
      .then((res) => {
        if (cancelled) return;
        const profile = res.data?.data;
        if (profile) {
          setUser(profile);
          writeUserSnapshot(profile);
        }
      })
      .catch((error) => {
        if (cancelled) return;
        const status = error?.response?.status;
        if (status === 401 || status === 403) {
          clearSessionStorage();
          setToken(null);
          setUser(null);
        }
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
        clearQueryCache();
        setToken(data.token);
        setUser(data.user);
        localStorage.setItem(TOKEN_KEY, data.token);
        writeUserSnapshot(data.user);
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
        clearQueryCache();
        setToken(data.token);
        setUser(data.user);
        localStorage.setItem(TOKEN_KEY, data.token);
        writeUserSnapshot(data.user);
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

  const updateUser = (nextUser) => {
    setUser(nextUser || null);
    writeUserSnapshot(nextUser || null);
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
      clearSessionStorage();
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
        updateUser,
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
