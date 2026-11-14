/** Порядок и подписи уровней критичности (совпадают с App\Enum\Severity). */
export const SEVERITIES = ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'UNKNOWN'];

export const SEVERITY_LABELS = {
    CRITICAL: 'Критическая',
    HIGH: 'Высокая',
    MEDIUM: 'Средняя',
    LOW: 'Низкая',
    UNKNOWN: 'Неизвестно',
};

export const STATUS_LABELS = {
    pending: 'В очереди',
    running: 'Сканируется',
    done: 'Готово',
    failed: 'Ошибка',
};

/** Статусы, при которых сканирование ещё идёт. */
export const ACTIVE_STATUSES = ['pending', 'running'];

/**
 * @param {string|null|undefined} iso дата в формате ATOM
 * @param {boolean} [withTime]
 */
export function formatDate(iso, withTime = true) {
    if (!iso) {
        return '—';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }
    return date.toLocaleString('ru-RU', withTime
        ? { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }
        : { day: '2-digit', month: '2-digit', year: 'numeric' });
}

/**
 * Склонение существительных: plural(5, ['уязвимость', 'уязвимости', 'уязвимостей']).
 * @param {number} n
 * @param {[string, string, string]} forms
 */
export function plural(n, forms) {
    const abs = Math.abs(n) % 100;
    const last = abs % 10;
    if (abs > 10 && abs < 20) return forms[2];
    if (last > 1 && last < 5) return forms[1];
    if (last === 1) return forms[0];
    return forms[2];
}
