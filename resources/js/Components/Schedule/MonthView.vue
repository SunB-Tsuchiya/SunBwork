<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { TooltipContent, TooltipPortal, TooltipProvider, TooltipRoot, TooltipTrigger } from 'reka-ui';
import { addDays, jstToday } from '@/Components/Clerk/clerkCalendarDates';
import { useJapaneseHolidays } from '@/Composables/useJapaneseHolidays';
import { calendarMonthTiming } from '@/utils/personalMonthCalendar';
import clerkHolidayDefaults from '../../../data/clerk_holidays.json';

const props = defineProps({
    selectableRange: { type: Boolean, default: false },
    expanded: { type: Boolean, default: false },
    weekStarts: { type: Array, default: null },
    weekHeight: { type: Number, default: null },
    eventsByDate: { type: Map, default: null },
    memosByDate: { type: Map, default: null },
    selectedDate: { type: String, default: '' },
    year:         { type: Number, required: true },
    month:        { type: Number, required: true },  // 1-12
    events:       { type: Array,  default: () => [] },
    reservations: { type: Array,  default: () => [] },
    rooms:        { type: Array,  default: () => [] },
});

const emit = defineEmits(['date-click', 'event-click', 'room-click', 'range-select', 'show-day']);

const { isHoliday, holidayName, fetchHolidays } = useJapaneseHolidays();
onMounted(fetchHolidays);

const dragStart = ref('');
const dragEnd = ref('');
let suppressClick = false;
function beginRange(day, event) {
    if (!props.selectableRange || !day || event.button !== 0 || event.pointerType === 'touch') return;
    event.preventDefault(); dragStart.value = dateStr(day); dragEnd.value = dragStart.value;
}
function finishRange(day) {
    if (!props.selectableRange || !dragStart.value || !day) return;
    const date = dateStr(day);
    if (date !== dragStart.value) { const sorted = [dragStart.value,date].sort(); suppressClick = true; emit('range-select',{start:sorted[0],end:sorted[1]}); }
    dragStart.value='';dragEnd.value='';
}
function clearRange() { dragStart.value='';dragEnd.value=''; }
function dateKey(day,event) { if((props.selectableRange || props.expanded) && day && (event.key === 'Enter' || event.key === ' ') && event.target === event.currentTarget){event.preventDefault();emit('date-click',dateStr(day),event.currentTarget);} }
function clickDate(day,event) { if(suppressClick){suppressClick=false;return;} if(day)emit('date-click',dateStr(day),event?.currentTarget); }
onMounted(()=>document.addEventListener('pointerup',clearRange));
onUnmounted(()=>document.removeEventListener('pointerup',clearRange));

const DAYS = ['日', '月', '火', '水', '木', '金', '土'];

const weeks = computed(() => {
    if (props.weekStarts) {
        return props.weekStarts.map(week => Array.from({ length: 7 }, (_, index) => addDays(week, index)));
    }
    const firstDay = new Date(props.year, props.month - 1, 1);
    const lastDay  = new Date(props.year, props.month,     0);
    const startDow = firstDay.getDay(); // 0=日曜

    const cells = [];
    // 先月の空白セル
    for (let i = 0; i < startDow; i++) cells.push(null);
    // 当月セル
    for (let d = 1; d <= lastDay.getDate(); d++) {
        cells.push(new Date(props.year, props.month - 1, d));
    }
    // 末尾を7の倍数に
    while (cells.length % 7 !== 0) cells.push(null);

    const result = [];
    for (let i = 0; i < cells.length; i += 7) result.push(cells.slice(i, i + 7));
    return result;
});

function dateStr(d) {
    if (!d) return '';
    return typeof d === 'string' ? d : d.toLocaleDateString('sv-SE');
}

const indexedEvents = computed(() => {
    if (props.eventsByDate) return props.eventsByDate;
    const index = new Map();
    const ordered = [...props.events].sort((a, b) => Number(b._source === 'personal-work') - Number(a._source === 'personal-work'));
    for (const event of ordered) {
        const key = new Date(event.starts_at).toLocaleDateString('sv-SE');
        const events = index.get(key) ?? [];
        events.push(event);
        index.set(key, events);
    }
    return index;
});
const eventsOnDate = day => indexedEvents.value.get(dateStr(day)) ?? [];
const eventLimit = computed(() => props.expanded ? 5 : 3);
function annualEventRows(day) {
    return eventsOnDate(day).slice(0, eventLimit.value).map(event => ({
        event,
        timing: calendarMonthTiming(event, day),
    }));
}

function annualHoliday(day) {
    return holidayName(day) ?? clerkHolidayDefaults.years[day.slice(0, 4)]?.[day] ?? null;
}

function annualDayPalette(day, weekday) {
    if (weekday === 0 || annualHoliday(day)) return 'bg-red-50';
    return weekday === 6 ? 'bg-blue-50' : 'bg-white';
}

function annualDateColor(day, weekday) {
    if (weekday === 0 || annualHoliday(day)) return 'text-red-600';
    return weekday === 6 ? 'text-blue-600' : 'text-gray-900';
}

function isRangeDay(day) {
    if (!props.selectableRange || !day || !dragStart.value) return false;
    const [first, last] = [dragStart.value, dragEnd.value].sort();
    const date = dateStr(day);
    return date >= first && date <= last;
}


function isToday(d) {
    if (!d) return false;
    return dateStr(d) === (props.weekStarts ? jstToday() : new Date().toLocaleDateString('sv-SE'));
}

function eventColor(e) {
    if (e._custom_color) return e._custom_text_color ? '' : 'text-white';
    if (!e.is_own && !(e.as_attendee && e.my_attendee_status === 'accepted')) {
        return 'bg-gray-200 text-gray-600';
    }
    const colors = ['bg-blue-500', 'bg-green-500', 'bg-purple-500', 'bg-orange-500'];
    return colors[(e.id ?? 0) % colors.length] + ' text-white';
}

function eventStyle(e) {
    const style = e._custom_color ? {
        backgroundColor: e._custom_color,
        ...(e._custom_text_color ? { color: e._custom_text_color } : {}),
        ...(e._custom_border_color ? { borderColor: e._custom_border_color, borderWidth: '1px' } : {}),
    } : {};
    if (e.completed) style.opacity = '0.45';
    return style;
}

function reservationsOnDate(d) {
    if (!d) return [];
    const ds = dateStr(d);
    return props.reservations.filter(r =>
        new Date(r.starts_at).toLocaleDateString('sv-SE') === ds
    );
}

function roomColor(res) {
    const room = props.rooms.find(r => r.id === res.meeting_room_id);
    return room?.color || '#6b7280';
}

function roomName(res) {
    const room = props.rooms.find(r => r.id === res.meeting_room_id);
    return room?.name ?? '会議室';
}

function fmtResTime(isoStr) {
    const d = new Date(isoStr);
    return `${String(d.getHours()).padStart(2,'0')}:${String(d.getMinutes()).padStart(2,'0')}`;
}
</script>

<template>
    <TooltipProvider :delay-duration="250">
    <div class="select-none rounded-lg border-gray-200" :class="weekStarts ? 'border-x' : 'overflow-hidden border'">
        <!-- 曜日ヘッダー -->
        <div class="grid grid-cols-7 border-b border-gray-200 bg-gray-50" :class="{ 'sticky top-0 z-10': weekStarts }">
            <div v-for="(day, i) in DAYS" :key="i"
                class="py-2 text-center text-xs font-medium"
                :class="weekStarts
                    ? (i === 0 ? 'bg-red-50 text-red-600' : i === 6 ? 'bg-blue-50 text-blue-600' : 'bg-white text-gray-700')
                    : (i === 0 ? 'text-red-500' : i === 6 ? 'text-blue-500' : 'text-gray-600')">
                {{ day }}
            </div>
        </div>

        <!-- 日付グリッド -->
        <div v-for="(week, wi) in weeks" :key="weekStarts ? week[0] : wi" class="grid grid-cols-7"
            :style="weekHeight ? { height: weekHeight + 'px' } : undefined">
            <div v-for="(day, di) in week" :key="di"
                class="min-w-0 border-b border-r p-1 last:border-r-0"
                :class="[
                    expanded ? 'min-h-32 border-gray-200' : 'min-h-24 border-gray-100',
                    weekStarts ? 'overflow-hidden' : '',
                    weekStarts && dateStr(day).endsWith('-01') ? 'border-t-2 border-t-blue-300' : '',
                    isRangeDay(day) ? 'bg-blue-100' : weekStarts ? annualDayPalette(day, di) : (day ? 'hover:bg-blue-50' : 'bg-gray-50'),
                    day ? 'cursor-pointer' : '',
                    weekStarts && isToday(day) ? 'ring-2 ring-inset ring-purple-600' : '',
                    day && selectedDate === dateStr(day) && !(weekStarts && isToday(day)) ? 'ring-2 ring-inset ring-blue-400' : '',
                    !weekStarts && !isRangeDay(day) && (isToday(day) || (day && selectedDate === dateStr(day))) ? 'bg-blue-50' : '',
                ]"
                @pointerdown="beginRange(day,$event)" @pointerenter="dragStart && day && (dragEnd=dateStr(day))" @pointerup="finishRange(day)"
                :tabindex="(selectableRange || expanded) && day ? 0 : undefined"
                :aria-label="expanded && day ? `${dateStr(day)}${weekStarts && annualHoliday(day) ? ` ${annualHoliday(day)}` : ''}の予定を表示` : undefined"
                @keydown="dateKey(day,$event)"
                @click="clickDate(day,$event)">
                <div v-if="weekStarts" class="mb-1 min-h-8 text-right" :class="annualDateColor(day, di)">
                    <div class="flex items-center justify-end gap-1">
                        <TooltipRoot v-if="memosByDate?.has(day)" ignore-non-keyboard-focus>
                            <TooltipTrigger type="button"
                                class="mr-auto rounded bg-amber-100 px-0.5 text-[10px] font-medium leading-4 text-amber-900 hover:bg-amber-200 focus-visible:outline-blue-600"
                                :aria-label="`${day}の予定メモを表示`"
                                @pointerdown.stop @click.stop="$emit('show-day', day, $event.currentTarget)">メモ</TooltipTrigger>
                            <TooltipPortal>
                                <TooltipContent side="top" :side-offset="6" :collision-padding="8" hide-when-detached
                                    class="z-50 max-h-[min(50dvh,18rem)] max-w-[min(24rem,calc(100vw-1rem))] overflow-y-auto overscroll-contain rounded border border-gray-200 bg-white px-3 py-2 text-xs text-gray-900 shadow-lg">
                                    <ul class="divide-y divide-gray-200">
                                        <li v-for="memo in memosByDate.get(day)" :key="memo.id" class="py-1.5 first:pt-0 last:pb-0">
                                            <p v-if="memo.note && !memo.note.startsWith(memo.title)" class="break-words font-semibold">{{ memo.title }}</p>
                                            <p class="whitespace-pre-wrap break-words">{{ memo.note || memo.title }}</p>
                                        </li>
                                    </ul>
                                </TooltipContent>
                            </TooltipPortal>
                        </TooltipRoot>
                        <span class="text-xs font-medium">{{ Number(day.slice(5, 7)) }}/{{ Number(day.slice(-2)) }}</span>
                    </div>
                    <div v-if="annualHoliday(day)" class="truncate text-[10px] leading-4" :title="annualHoliday(day)">{{ annualHoliday(day) }}</div>
                </div>
                <div v-else-if="day" class="mb-1 inline-flex h-6 w-6 items-center justify-center text-xs font-medium"
                    :class="[
                        isToday(day) ? 'rounded-full bg-blue-600 text-white' : '',
                        di === 0 || (!isToday(day) && isHoliday(dateStr(day))) ? 'text-red-500' : di === 6 ? 'text-blue-500' : 'text-gray-700',
                        isToday(day) ? '!text-white' : '',
                    ]"
                    :title="holidayName(dateStr(day)) ?? undefined">
                    {{ typeof day === 'string' ? Number(day.slice(-2)) : day.getDate() }}
                </div>

                <!-- イベント -->
                <template v-if="weekStarts">
                    <TooltipRoot v-for="{ event, timing } in annualEventRows(day)" :key="event.id" ignore-non-keyboard-focus>
                        <TooltipTrigger type="button"
                            class="mb-0.5 flex w-full cursor-pointer items-baseline gap-1 rounded px-1 py-0.5 text-left text-xs focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-900"
                            :class="eventColor(event)" :style="eventStyle(event)"
                            @pointerdown.stop @click.stop="$emit('event-click', event)">
                            <span v-if="timing.label" class="shrink-0 tabular-nums">{{ timing.label }}</span>
                            <span class="min-w-0 truncate">{{ event.title }}</span>
                        </TooltipTrigger>
                        <TooltipPortal>
                            <TooltipContent side="top" :side-offset="6" :collision-padding="8" hide-when-detached
                                class="z-50 max-w-[min(20rem,calc(100vw-1rem))] space-y-1 break-words rounded border border-gray-200 bg-white px-3 py-2 text-xs text-gray-900 shadow-lg">
                                <p class="font-semibold">{{ event._personal_item?.title ?? event.title }}</p>
                                <p v-if="timing.detail" class="font-medium tabular-nums text-gray-700">{{ timing.detail }}</p>
                                <p v-if="event.destination" class="line-clamp-2">{{ event.destination }}</p>
                                <p v-if="event._personal_item?.note || event.body" class="line-clamp-3 whitespace-pre-line">{{ event._personal_item?.note || event.body }}</p>
                            </TooltipContent>
                        </TooltipPortal>
                    </TooltipRoot>
                </template>
                <template v-else>
                    <component :is="expanded ? 'button' : 'div'" v-for="ev in eventsOnDate(day).slice(0, eventLimit)" :key="ev.id"
                        :type="expanded ? 'button' : undefined"
                        class="mb-0.5 cursor-pointer truncate rounded px-1 text-xs"
                        :class="[eventColor(ev), expanded ? 'block w-full py-0.5 text-left' : '']"
                        :style="eventStyle(ev)"
                        @pointerdown.stop @click.stop="$emit('event-click', ev)">
                        {{ ev.title }}
                    </component>
                </template>
                <template v-if="eventsOnDate(day).length > eventLimit">
                    <button v-if="expanded" type="button" class="whitespace-nowrap rounded px-0.5 text-left text-xs font-medium text-blue-700 underline hover:bg-blue-100"
                        :aria-label="`ほか ${eventsOnDate(day).length - eventLimit} 件を表示`"
                        @pointerdown.stop @click.stop="$emit('show-day', dateStr(day), $event.currentTarget)">
                        <span class="hidden sm:inline">ほか {{ eventsOnDate(day).length - eventLimit }} 件</span>
                        <span class="sm:hidden" aria-hidden="true">+{{ eventsOnDate(day).length - eventLimit }}</span>
                    </button>
                    <div v-else class="text-[10px] text-gray-500">ほか {{ eventsOnDate(day).length - eventLimit }} 件</div>
                </template>

                <!-- 会議室予約 -->
                <div v-for="res in reservationsOnDate(day)" :key="'r' + res.id"
                    class="mb-0.5 cursor-pointer truncate rounded px-1 text-[10px] text-white"
                    :style="{ background: roomColor(res) }"
                    @click.stop="$emit('room-click', res)">
                    🏢 {{ fmtResTime(res.starts_at) }} [{{ roomName(res) }}] {{ res.title }}
                </div>
            </div>
        </div>
    </div>
    </TooltipProvider>
</template>
