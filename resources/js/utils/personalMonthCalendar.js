import { CLERK_EVENT_COLORS } from '@/Components/Clerk/clerkEventColors';
export const personalItemTypes = { event: '個人予定', memo: '日付メモ', deadline: '締め切り', todo: 'TODO' };
export const personalItemColors = CLERK_EVENT_COLORS;
export function isCalendarJob(event) {
    return event._source === 'personal-work' || Boolean(event.project_job_assignment_id || event._work_entry?.id);
}
export function personalMonthEvents(items, start, end) {
    const result = [];
    for (const item of items) {
        if (!item.start_date) continue;
        const first = item.start_date > start ? item.start_date : start;
        const last = (item.end_date || item.start_date) < end ? (item.end_date || item.start_date) : end;
        for (let day = first; day <= last;) {
            const color = personalItemColors[item.color_key] || personalItemColors.indigo;
            result.push({ id: `personal-item-${item.id}-${day}`, title: `${item.completed ? '✓ ' : ''}${item.overdue ? '期限超過 ' : ''}${item.item_type === 'memo' ? '【メモ】' : item.item_type === 'todo' ? '□ ' : item.item_type === 'deadline' ? '【締切】' : ''}${item.title}`,
                starts_at: `${day}T${day === item.start_date && item.start_time ? item.start_time : '00:00'}:00`,
                ends_at: `${day}T23:59:59`, is_own: true, _custom_color: color.hex, _custom_text_color: color.text,
                all_day: item.all_day, completed: item.completed, _personal_item: item });
            const next = new Date(day + 'T12:00:00'); next.setDate(next.getDate() + 1); day = next.toLocaleDateString('sv-SE');
        }
    }
    return result;
}

// Calendar feeds use both JST wall times and timestamps with explicit offsets.
const calendarTimeZone = { timeZone: 'Asia/Tokyo' };
const hasOffset = (value) => /(?:Z|[+-]\d{2}:?\d{2})$/i.test(value);
function calendarInstant(value) {
    if (!value) return null;
    const iso = value.replace(' ', 'T');
    const date = new Date(hasOffset(iso) ? iso : iso.length === 10 ? iso + 'T00:00:00+09:00' : iso + '+09:00');
    return Number.isNaN(date.getTime()) ? null : date;
}

export function eventsByCalendarDate(events, start, end) {
    const days = new Map();
    for (const event of events) {
        const begins = calendarInstant(event.starts_at);
        if (!begins) continue;
        const ends = calendarInstant(event.ends_at);
        const first = begins.toLocaleDateString('sv-SE', calendarTimeZone);
        const last = ends > begins ? new Date(ends - 1).toLocaleDateString('sv-SE', calendarTimeZone) : first;
        for (let day = first < start ? start : first; day <= last && day <= end;) {
            const rows = days.get(day) ?? [];
            rows.push(event);
            days.set(day, rows);
            const next = new Date(day + 'T12:00:00+09:00');
            next.setTime(next.getTime() + 86_400_000);
            day = next.toLocaleDateString('sv-SE', calendarTimeZone);
        }
    }
    return days;
}

export function calendarAgendaTime(event, day) {
    if (event._personal_item?.item_type === 'memo') return '';
    if (event.all_day || event._personal_item?.all_day) return '終日';
    const begins = calendarInstant(event.starts_at);
    if (!begins || begins.toLocaleDateString('sv-SE', calendarTimeZone) !== day) return '継続';
    return begins.toLocaleTimeString('ja-JP', { ...calendarTimeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
}
