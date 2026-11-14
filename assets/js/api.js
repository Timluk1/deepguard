/**
 * Тонкая обёртка над fetch для JSON API DepGuard.
 * - cookie сессии отправляются (credentials: 'same-origin');
 * - для POST/PUT/PATCH/DELETE добавляется заголовок X-CSRF-Token;
 * - 204 → null; 401 → переход на страницу входа; прочие ошибки → ApiError.
 */

const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
const LOGIN_URL = '/login';

export class ApiError extends Error {
    /**
     * @param {string} message
     * @param {number} status
     * @param {unknown} [data]
     */
    constructor(message, status, data = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.data = data;
    }
}

/**
 * @param {string} url
 * @param {{method?: string, body?: unknown, csrfToken?: string, query?: Record<string, string|number|null|undefined>}} [options]
 * @returns {Promise<any>}
 */
export async function request(url, { method = 'GET', body, csrfToken, query } = {}) {
    const upperMethod = method.toUpperCase();
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }
    if (MUTATING_METHODS.includes(upperMethod) && csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
    }

    let response;
    try {
        response = await fetch(withQuery(url, query), {
            method: upperMethod,
            headers,
            credentials: 'same-origin',
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });
    } catch (e) {
        throw new ApiError('Не удалось связаться с сервером. Проверьте подключение.', 0);
    }

    if (response.status === 401) {
        window.location.href = LOGIN_URL;
        throw new ApiError('Требуется вход в систему.', 401);
    }

    if (response.status === 204) {
        return null;
    }

    let data = null;
    const contentType = response.headers.get('Content-Type') || '';
    if (contentType.includes('json')) {
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
    }

    if (!response.ok) {
        const message = data && typeof data.error === 'string'
            ? data.error
            : `Ошибка запроса (${response.status}).`;
        throw new ApiError(message, response.status, data);
    }

    return data;
}

/**
 * @param {string} url
 * @param {Record<string, string|number|null|undefined>} [query]
 */
function withQuery(url, query) {
    if (!query) {
        return url;
    }
    const params = new URLSearchParams();
    Object.entries(query).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            params.append(key, String(value));
        }
    });
    const qs = params.toString();
    if (!qs) {
        return url;
    }
    return url + (url.includes('?') ? '&' : '?') + qs;
}

/**
 * Клиент с привязанным CSRF-токеном.
 * @param {string} csrfToken
 */
export function createApi(csrfToken) {
    return {
        get: (url, query) => request(url, { method: 'GET', query }),
        post: (url, body) => request(url, { method: 'POST', body, csrfToken }),
        del: (url) => request(url, { method: 'DELETE', csrfToken }),
    };
}
