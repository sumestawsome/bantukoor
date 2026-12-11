import api from './api';

const responseCache = new Map();
const inFlightRequests = new Map();

function getActiveScopeKey() {
  try {
    const token = localStorage.getItem('bantukoor_token') || 'anon';
    const snapshotRaw = localStorage.getItem('bantukoor_user_snapshot');
    if (snapshotRaw) {
      const parsed = JSON.parse(snapshotRaw);
      if (parsed?.id) {
        return `u:${parsed.id}:t:${token.slice(0, 8)}`;
      }
    }
    return `t:${token.slice(0, 8)}`;
  } catch {
    return 'anon';
  }
}

function stableStringify(obj) {
  if (!obj || typeof obj !== 'object') return '';
  const keys = Object.keys(obj).sort();
  return keys
    .filter((k) => obj[k] !== undefined && obj[k] !== null && obj[k] !== '')
    .map((k) => `${k}=${JSON.stringify(obj[k])}`)
    .join('&');
}

function buildCacheKey(url, params) {
  const scope = getActiveScopeKey();
  const qs = stableStringify(params);
  return qs ? `${scope}|${url}?${qs}` : `${scope}|${url}`;
}

/**
 * GET terdeduplikasi dengan cache memori ber-TTL singkat (scoped per user).
 * Menghilangkan request ganda saat StrictMode double-mount atau navigasi antar tab cepat.
 */
export async function cachedGet(url, { params = undefined, ttlMs = 30000, force = false } = {}) {
  const key = buildCacheKey(url, params);
  const now = Date.now();

  if (!force) {
    const cached = responseCache.get(key);
    if (cached && now - cached.storedAt < ttlMs) {
      return cached.response;
    }

    const pending = inFlightRequests.get(key);
    if (pending) {
      return pending;
    }
  }

  const requestPromise = api
    .get(url, params ? { params } : undefined)
    .then((res) => {
      responseCache.set(key, {
        storedAt: Date.now(),
        response: res,
      });
      return res;
    })
    .finally(() => {
      inFlightRequests.delete(key);
    });

  inFlightRequests.set(key, requestPromise);
  return requestPromise;
}

export function invalidateQueryCache(urlPrefixes = []) {
  if (!Array.isArray(urlPrefixes) || urlPrefixes.length === 0) {
    responseCache.clear();
    return;
  }

  for (const key of responseCache.keys()) {
    const urlPart = key.split('|')[1] || '';
    if (urlPrefixes.some((prefix) => urlPart.startsWith(prefix))) {
      responseCache.delete(key);
    }
  }
}

export function clearQueryCache() {
  responseCache.clear();
  inFlightRequests.clear();
}
