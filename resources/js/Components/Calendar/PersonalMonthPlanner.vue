<script setup>
import { computed, nextTick, ref, toRefs, watch } from 'vue';
import { FIRST_YEAR, LAST_YEAR, YEAR_WEEK_HEIGHT, usePersonalYearScroll } from '@/Composables/usePersonalYearScroll';
import PersonalCalendarItemModal from './PersonalCalendarItemModal.vue';
import MonthView from '@/Components/Schedule/MonthView.vue';
import { calendarAgendaTime, eventsByCalendarDate, isCalendarJob, personalItemTypes, personalMonthEvents } from '@/utils/personalMonthCalendar';

const props = defineProps({
    year: Number,
    month: Number,
    navigation: { type: Object, default: null },
    eventsLoading: { type: Boolean, default: false },
    eventsError: { type: String, default: '' },
    events: { type: Array, default: () => [] },
    personalEnabled: { type: Boolean, default: true },
    ownerKey: { type: String, default: '' },
    state: { type: Object, required: true },
});
const emit = defineEmits(['event-click', 'add-scheduled-event', 'visible-week', 'go-to-date', 'reload-events']);
const { monthDisplay, data, loading, error, range } = toRefs(props.state);

const { scroller, weeks, onScroll } = usePersonalYearScroll(
    () => props.navigation,
    (week, middle) => emit('visible-week', week, middle),
);
const yearInput = ref(props.year);
const monthInput = ref(props.month);
watch(() => [props.year, props.month], ([year, month]) => {
    yearInput.value = year;
    monthInput.value = month;
});
function selectMonth() {
    if (!Number.isInteger(yearInput.value) || yearInput.value < FIRST_YEAR || yearInput.value > LAST_YEAR) return;
    emit('go-to-date', `${yearInput.value}-${String(monthInput.value).padStart(2, '0')}-01`);
}

const selectedDate = ref('');
const selectedDateLabel = computed(() => {
    const [, month, day] = selectedDate.value.split('-');
    return `${Number(month)}月${Number(day)}日`;
});
const agenda = ref(null);
const memoDraft = ref(null);
const memoEditor = ref(null);
const memoAddButton = ref(null);
let selectionTrigger;
const hiddenByDate = ref({});
const storageKey = computed(() => props.ownerKey && 'user_calendar_hidden_month_items_' + props.ownerKey);
watch(storageKey, (key) => {
    hiddenByDate.value = {};
    if (!key) return;
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (saved && typeof saved === 'object' && !Array.isArray(saved)) hiddenByDate.value = saved;
    } catch {}
}, { immediate: true });

const eventKey = event => String(event._personal_item ? 'personal-' + event._personal_item.id : event.id);
const isHidden = (day, event) => {
    const keys = hiddenByDate.value[day];
    return Array.isArray(keys) && keys.includes(eventKey(event));
};
const isMemo = event => event._personal_item?.item_type === 'memo';
function monthTypeOff(event) {
    if (!props.personalEnabled || event._is_diary || isMemo(event)) return '';
    if (isCalendarJob(event)) return monthDisplay.value.jobs ? '' : 'ジョブ表示オフ';
    if (event._personal_item?.item_type === 'todo') return monthDisplay.value.todos ? '' : 'TODO表示オフ';
    return monthDisplay.value.events ? '' : '予定表示オフ';
}
const allMonthEvents = computed(() => [
    ...props.events,
    ...(props.personalEnabled ? personalMonthEvents(data.value.items, range.value.start, range.value.end) : []),
]);
const memosByDate = computed(() => {
    const days = new Map();
    for (const event of allMonthEvents.value) {
        if (!isMemo(event)) continue;
        const memo = event._personal_item;
        if (isHidden(memo.start_date, event)) continue;
        const items = days.get(memo.start_date) ?? [];
        items.push(memo);
        days.set(memo.start_date, items);
    }
    return days;
});
const monthEvents = computed(() => allMonthEvents.value.filter(event => {
    if (isMemo(event) || monthTypeOff(event)) return false;
    const item = event._personal_item;
    return item?.item_type !== 'todo' || !item.completed || monthDisplay.value.completedTodos;
}));
const monthGrid = computed(() => {
    const days = eventsByCalendarDate(monthEvents.value, range.value.start, range.value.end);
    for (const [day, events] of days) {
        days.set(day, events.filter(event => !isHidden(day, event))
            .sort((a, b) => Number(b._source === 'personal-work') - Number(a._source === 'personal-work')));
    }
    return days;
});
const dayEvents = computed(() => {
    const day = selectedDate.value;
    return day ? eventsByCalendarDate(allMonthEvents.value, day, day).get(day) ?? [] : [];
});
const agendaEvents = computed(() => dayEvents.value.filter(event => !isMemo(event)).map(event => ({
    event, time: calendarAgendaTime(event, selectedDate.value), key: eventKey(event), displayOff: monthTypeOff(event),
    type: personalItemTypes[event._personal_item?.item_type] ?? (isCalendarJob(event) ? 'ジョブ' : '予定'),
})).sort((a, b) => a.time.localeCompare(b.time)));
const agendaMemos = computed(() => dayEvents.value.filter(isMemo));

function openMemo(item = null) {
    memoDraft.value = { item };
}
async function closeMemo() {
    memoDraft.value = null;
    await nextTick();
    memoAddButton.value?.focus({ preventScroll: true });
}
async function saveMemo() {
    if (!memoDraft.value) return;
    await closeMemo();
    await props.state.load();
}

async function showDay(day, trigger) {
    selectionTrigger = trigger ?? document.activeElement;
    selectedDate.value = day;
    await nextTick();
    if (agenda.value && !agenda.value.open) agenda.value.showModal();
}
function closeDay(restoreFocus = true) {
    if (restoreFocus && memoEditor.value && !memoEditor.value.canClose()) return false;
    memoDraft.value = null;
    agenda.value?.close();
    selectedDate.value = '';
    if (restoreFocus) selectionTrigger?.focus?.({ preventScroll: true });
    selectionTrigger = null;
    return true;
}
watch(() => [props.ownerKey, props.personalEnabled], () => closeDay(false));

function setMonthDisplay(event, visible) {
    const day = selectedDate.value;
    if (!day) return;
    const existing = hiddenByDate.value[day];
    const keys = new Set(Array.isArray(existing) ? existing : []);
    if (visible) keys.delete(eventKey(event));
    else keys.add(eventKey(event));
    if (keys.size) hiddenByDate.value[day] = [...keys];
    else delete hiddenByDate.value[day];
    if (storageKey.value) {
        try { localStorage.setItem(storageKey.value, JSON.stringify(hiddenByDate.value)); } catch {}
    }
}
function addItem(type) {
    const day = selectedDate.value;
    if (!closeDay()) return;
    if (type === 'scheduled') emit('add-scheduled-event', day);
    else props.state.create(day, '', type);
}
function clicked(event) {
    if (selectedDate.value && !closeDay()) return;
    if (event._personal_item) props.state.edit(event._personal_item);
    else emit('event-click', event);
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
            <form class="flex flex-wrap items-center gap-2" @submit.prevent="selectMonth">
                <label class="flex items-center gap-1">
                    <input v-model.number="yearInput" required type="number" :min="FIRST_YEAR" :max="LAST_YEAR" aria-label="表示する年"
                        class="w-24 rounded border-gray-300 py-1 text-sm" />年
                </label>
                <select v-model.number="monthInput" aria-label="表示する月" class="rounded border-gray-300 py-1 pl-2 pr-7 text-sm">
                    <option v-for="value in 12" :key="value" :value="value">{{ value }}月</option>
                </select>
                <button type="submit" class="rounded border px-3 py-1 hover:bg-blue-50">移動</button>
            </form>
            <details v-if="personalEnabled" class="relative">
                <summary class="cursor-pointer rounded border px-3 py-1 hover:bg-blue-50">表示</summary>
                <fieldset class="z-20 mt-1 w-max space-y-2 rounded border border-gray-200 bg-white p-3 shadow-lg sm:absolute sm:left-0">
                    <legend class="sr-only">月間カレンダーに表示する項目</legend>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" :checked="monthDisplay.events" @change="state.setMonthFilter('events', $event.target.checked)" />予定
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" :checked="monthDisplay.todos" @change="state.setMonthFilter('todos', $event.target.checked)" />TODO
                    </label>
                    <label class="ml-5 flex items-center gap-2" :class="{ 'text-gray-500': !monthDisplay.todos }">
                        <input type="checkbox" :checked="monthDisplay.completedTodos" :disabled="!monthDisplay.todos"
                            @change="state.setMonthFilter('completedTodos', $event.target.checked)" />完了したTODOも表示
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" :checked="monthDisplay.jobs" @change="state.setMonthFilter('jobs', $event.target.checked)" />ジョブ
                    </label>
                </fieldset>
            </details>
            <span v-if="loading || eventsLoading" role="status" class="text-xs text-gray-500">予定を読み込み中…</span>
        </div>
        <p v-if="eventsError" role="alert" class="rounded bg-red-50 p-3 text-sm text-red-700">{{ eventsError }} <button type="button" class="underline" @click="emit('reload-events')">再読み込み</button></p>
        <p v-if="error" role="alert" class="rounded bg-red-50 p-3 text-sm text-red-700">{{ error }} <button type="button" class="underline" @click="state.load">再読み込み</button></p>
        <p v-if="data.truncated" class="text-sm text-amber-800">読み込み範囲の個人予定が500件を超え、表示上限に達しています。</p>

        <Teleport to="body">
        <dialog v-if="selectedDate" ref="agenda" aria-labelledby="calendar-selected-date"
            class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] overflow-auto rounded-xl border border-blue-200 bg-white p-4 shadow-xl backdrop:bg-black/40"
            :class="memoDraft ? 'max-w-5xl' : 'max-w-3xl'"
            @cancel.prevent="closeDay()">

            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="calendar-selected-date" class="font-semibold text-gray-900">{{ selectedDateLabel }}の予定</h3>
                <div class="flex items-center gap-3">
                    <details>
                        <summary class="cursor-pointer rounded bg-blue-600 px-3 py-1.5 text-sm text-white">＋追加</summary>
                        <div class="mt-2 flex flex-wrap gap-2 text-sm">
                            <button type="button" class="rounded border px-3 py-1.5 hover:bg-blue-50" @click="addItem('scheduled')">会議などの予定</button>
                            <template v-if="personalEnabled">
                                <button v-for="type in ['event', 'todo', 'deadline']" :key="type" type="button"
                                    class="rounded border px-3 py-1.5 hover:bg-blue-50" @click="addItem(type)">{{ personalItemTypes[type] }}</button>
                            </template>
                        </div>
                    </details>
                    <button type="button" class="rounded border px-3 py-1.5 text-sm hover:bg-blue-50" @click="closeDay()">閉じる</button>
                </div>
            </div>
            <div class="mt-3 grid items-start gap-4" :class="{ 'lg:grid-cols-[minmax(0,1fr)_minmax(17rem,0.65fr)]': memoDraft }">
                <div class="min-w-0">
                    <p v-if="loading || eventsLoading" role="status" class="text-sm text-gray-500">予定を読み込み中…</p>
                    <p v-else-if="error || eventsError" role="alert" class="mt-3 text-sm text-red-700">一部の予定を取得できませんでした。
                        <button type="button" class="underline" @click="state.load(); emit('reload-events')">再読み込み</button></p>
                    <p v-else-if="!agendaEvents.length" class="mt-3 text-sm text-gray-500">この日の予定はありません。</p>
                    <ul v-if="agendaEvents.length" class="mt-2 divide-y">
                        <li v-for="{ event, time, type, key, displayOff } in agendaEvents" :key="key"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                            <span class="min-w-10 text-xs text-gray-600">{{ time }}</span>
                            <span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ type }}</span>
                            <button type="button" class="min-w-0 flex-1 break-words rounded px-2 py-1 text-left text-blue-800 hover:bg-blue-50 focus-visible:bg-blue-50"
                                @click="clicked(event)">{{ event._personal_item?.title ?? event.title }} <span aria-hidden="true">›</span></button>
                            <label class="flex shrink-0 items-center gap-1.5 text-xs text-gray-700">
                                <input type="checkbox" :checked="!isHidden(selectedDate, event) && !displayOff" :disabled="Boolean(displayOff)"
                                    :aria-label="`${event._personal_item?.title ?? event.title}を月間に表示`"
                                    @change="setMonthDisplay(event, $event.target.checked)" />{{ displayOff || '月間に表示' }}
                            </label>
                        </li>
                    </ul>
                    <section v-if="personalEnabled" aria-labelledby="calendar-memo-heading" class="mt-4 border-t border-gray-200 pt-3">
                        <div class="flex items-center justify-between gap-3">
                            <h4 id="calendar-memo-heading" class="font-semibold text-gray-900">予定メモ</h4>
                            <button ref="memoAddButton" type="button" :disabled="Boolean(memoDraft)"
                                class="rounded border px-2.5 py-1 text-sm text-blue-700 hover:bg-blue-50 disabled:opacity-50"
                                @click="openMemo()">＋メモを追加</button>
                        </div>
                        <ul v-if="agendaMemos.length" class="mt-2 divide-y divide-gray-100">
                            <li v-for="event in agendaMemos" :key="eventKey(event)" class="py-2 text-sm">
                                <p v-if="event._personal_item.note && !event._personal_item.note.startsWith(event._personal_item.title)"
                                    class="break-words font-medium">{{ event._personal_item.title }}</p>
                                <p class="whitespace-pre-wrap break-words">{{ event._personal_item.note || event._personal_item.title }}</p>
                                <div class="mt-1 flex flex-wrap items-center gap-3 text-xs">
                                    <button type="button" :disabled="Boolean(memoDraft)" class="text-blue-700 underline disabled:opacity-50"
                                        @click="openMemo(event._personal_item)">編集</button>
                                    <label class="flex items-center gap-1.5 text-gray-700">
                                        <input type="checkbox" :checked="!isHidden(selectedDate, event)"
                                            :aria-label="`${event._personal_item.title}のメモを月間に表示`"
                                            @change="setMonthDisplay(event, $event.target.checked)" />月間に目印を表示
                                    </label>
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>
                <PersonalCalendarItemModal v-if="memoDraft" ref="memoEditor" inline-memo
                    type="memo" :date="selectedDate" :item="memoDraft.item" @close="closeMemo" @saved="saveMemo" />
            </div>
        </dialog>
        </Teleport>

        <div ref="scroller" tabindex="0" role="region" aria-label="年間の予定をスクロール"
            class="max-h-[min(780px,72vh)] overflow-auto overscroll-contain rounded-lg border-y border-gray-200 focus-visible:outline-blue-600"
            @scroll.passive="onScroll">
            <MonthView :year="year" :month="month" :week-starts="weeks" :week-height="YEAR_WEEK_HEIGHT"
                :events-by-date="monthGrid" :memos-by-date="memosByDate" :selected-date="selectedDate" :selectable-range="personalEnabled"
                expanded @date-click="showDay" @show-day="showDay"
                @range-select="state.create($event.start, $event.end)" @event-click="clicked" />
        </div>
    </div>
</template>
