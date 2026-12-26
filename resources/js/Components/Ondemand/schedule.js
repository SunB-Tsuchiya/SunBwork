// スケジュールボードの列・色・日付の扱い

export const COLUMNS = [
    { key: 'scheduled', label: '入稿予定', color: 'border-purple-400 bg-purple-50', header: 'bg-purple-100 text-purple-800', barText: 'text-purple-800', badge: 'bg-purple-100 text-purple-800', button: 'bg-purple-500 hover:bg-purple-600' },
    { key: 'working', label: '作業中', color: 'border-blue-400 bg-blue-50', header: 'bg-blue-100 text-blue-800', barText: 'text-blue-800', badge: 'bg-blue-100 text-blue-800', button: 'bg-blue-500 hover:bg-blue-600' },
    { key: 'done', label: '作業完了', color: 'border-orange-400 bg-orange-50', header: 'bg-orange-100 text-orange-800', barText: 'text-orange-800', badge: 'bg-orange-100 text-orange-800', button: 'bg-orange-500 hover:bg-orange-600' },
    { key: 'delivered', label: '納品済み', color: 'border-green-500 bg-green-50', header: 'bg-green-100 text-green-800', barText: 'text-green-800', badge: 'bg-green-100 text-green-800', button: 'bg-green-600 hover:bg-green-700' },
];

export const statusBadge = (status) => COLUMNS.find((c) => c.key === status)?.badge ?? 'bg-gray-100 text-gray-700';

export const CARD_COLORS = {
    indigo: { swatch: 'bg-indigo-400', border: 'border-indigo-400', bg: 'bg-indigo-100', textMain: 'text-indigo-900', textSub: 'text-indigo-600' },
    blue: { swatch: 'bg-blue-400', border: 'border-blue-400', bg: 'bg-blue-100', textMain: 'text-blue-900', textSub: 'text-blue-600' },
    cyan: { swatch: 'bg-cyan-400', border: 'border-cyan-400', bg: 'bg-cyan-100', textMain: 'text-cyan-900', textSub: 'text-cyan-700' },
    teal: { swatch: 'bg-teal-500', border: 'border-teal-500', bg: 'bg-teal-100', textMain: 'text-teal-900', textSub: 'text-teal-700' },
    green: { swatch: 'bg-green-500', border: 'border-green-500', bg: 'bg-green-100', textMain: 'text-green-900', textSub: 'text-green-700' },
    yellow: { swatch: 'bg-yellow-400', border: 'border-yellow-400', bg: 'bg-yellow-100', textMain: 'text-yellow-900', textSub: 'text-yellow-700' },
    orange: { swatch: 'bg-orange-400', border: 'border-orange-400', bg: 'bg-orange-100', textMain: 'text-orange-900', textSub: 'text-orange-700' },
    red: { swatch: 'bg-red-400', border: 'border-red-400', bg: 'bg-red-100', textMain: 'text-red-900', textSub: 'text-red-700' },
    pink: { swatch: 'bg-pink-400', border: 'border-pink-400', bg: 'bg-pink-100', textMain: 'text-pink-900', textSub: 'text-pink-700' },
    purple: { swatch: 'bg-purple-400', border: 'border-purple-400', bg: 'bg-purple-100', textMain: 'text-purple-900', textSub: 'text-purple-600' },
    gray: { swatch: 'bg-gray-400', border: 'border-gray-400', bg: 'bg-gray-200', textMain: 'text-gray-800', textSub: 'text-gray-600' },
};

export const ymd = (value) => (value ? String(value).split('T')[0].replace(/\//g, '-') : '');

export const shortDate = (value) => {
    const d = ymd(value).split('-');
    return d.length === 3 ? `${Number(d[1])}/${Number(d[2])}` : '—';
};

// 「1205」「12/5」のような入力を日付にする。12月に入力した1月は翌年
export function parseToYMD(raw) {
    const cleaned = String(raw ?? '').trim().replace(/[^0-9/]/g, '');
    let month = 0;
    let day = 0;
    if (cleaned.includes('/')) {
        [month, day] = cleaned.split('/').map((v) => parseInt(v, 10));
    } else if (cleaned.length >= 3) {
        const at = cleaned.length === 3 ? 1 : 2;
        month = parseInt(cleaned.slice(0, at), 10);
        day = parseInt(cleaned.slice(at, at + 2), 10);
    }
    if (!(month >= 1 && month <= 12 && day >= 1 && day <= 31)) return '';
    const now = new Date();
    const year = now.getFullYear() + (now.getMonth() === 11 && month === 1 ? 1 : 0);
    return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}
