import { computed, nextTick, onScopeDispose, ref, watch } from 'vue';
import { addDays, jstToday, stripRange, sunday } from '@/Components/Clerk/clerkCalendarDates';

export const YEAR_WEEK_HEIGHT = 176;
export const FIRST_YEAR = 1900;
export const LAST_YEAR = 2100;

export function personalYearWeeks(year) {
    const { start, end } = stripRange(year);
    const weeks = [];
    for (let week = start; week < end; week = addDays(week, 7)) weeks.push(week);
    return weeks;
}

export function personalYearRequestStart(week) {
    const origin = Date.UTC(1970, 0, 4);
    const weeks = Math.floor((Date.parse(week + 'T00:00:00Z') - origin) / (7 * 86_400_000));
    // Fetch every three weeks, leaving two weeks behind the visible range.
    return addDays(week, -(14 + ((weeks % 3 + 3) % 3) * 7));
}

export function usePersonalYearScroll(navigation, onVisibleWeek) {
    const scroller = ref(null);
    const firstDate = navigation()?.date || jstToday();
    const year = ref(Number(firstDate.slice(0, 4)));
    const weeks = computed(() => personalYearWeeks(year.value));
    const visibleWeek = ref(sunday(firstDate));
    let frame;
    let jumpSequence = 0;
    let positioning = false;

    async function position(date, nextYear, offset = 0) {
        const sequence = ++jumpSequence;
        positioning = true;
        year.value = nextYear;
        const week = sunday(date);
        visibleWeek.value = week;
        await nextTick();
        if (sequence !== jumpSequence) return;
        const index = weeks.value.indexOf(week);
        if (scroller.value && index >= 0) scroller.value.scrollTop = index * YEAR_WEEK_HEIGHT + offset;
        positioning = false;
    }

    watch(navigation, (request) => {
        if (!request?.date) return;
        position(request.date, Number(request.date.slice(0, 4)));
    }, { immediate: true });

    function onScroll() {
        if (positioning || frame != null) return;
        frame = requestAnimationFrame(() => {
            frame = null;
            if (positioning || !scroller.value) return;
            const { scrollTop } = scroller.value;
            const index = Math.min(weeks.value.length - 1, Math.max(0, Math.floor(scrollTop / YEAR_WEEK_HEIGHT)));
            const week = weeks.value[index];
            if (!week || week === visibleWeek.value) return;
            visibleWeek.value = week;
            const middle = addDays(week, 4);
            const nextYear = Number(middle.slice(0, 4));
            onVisibleWeek(week, middle);
            if (nextYear !== year.value && nextYear >= FIRST_YEAR && nextYear <= LAST_YEAR) {
                position(week, nextYear, scrollTop - index * YEAR_WEEK_HEIGHT);
            }
        });
    }

    onScopeDispose(() => {
        jumpSequence++;
        if (frame != null) cancelAnimationFrame(frame);
    });

    return { scroller, weeks, onScroll };
}
