<script setup>
import { computed, nextTick, ref, toRefs, watch } from 'vue';
import MonthView from '@/Components/Schedule/MonthView.vue';
import { calendarAgendaTime, eventsByCalendarDate, isCalendarJob, personalItemTypes, personalMonthEvents } from '@/utils/personalMonthCalendar';

const props = defineProps({
    year: Number,
    month: Number,
    events: { type: Array, default: () => [] },
    personalEnabled: { type: Boolean, default: true },
    ownerKey: { type: String, default: '' },
    state: { type: Object, required: true },
});
const emit = defineEmits(['event-click', 'add-scheduled-event']);
const { showJobs, showCompleted, data, loading, error, range } = toRefs(props.state);

const selectedDate = ref('');
const selectedDateLabel = computed(() => {
    const [, month, day] = selectedDate.value.split('-');
    return `${Number(month)}月${Number(day)}日`;
});
const agenda = ref(null);
const addMenu = ref(null);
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
const jobFiltered = event => props.personalEnabled && !showJobs.value && isCalendarJob(event);
const allMonthEvents = computed(() => [
    ...props.events,
    ...(props.personalEnabled ? personalMonthEvents(data.value.items, range.value.start, range.value.end) : []),
]);
const monthEvents = computed(() => allMonthEvents.value.filter(event => !jobFiltered(event)));
const monthGrid = computed(() => {
    const days = eventsByCalendarDate(monthEvents.value, range.value.start, range.value.end);
    for (const [day, events] of days) {
        days.set(day, events.filter(event => !isHidden(day, event))
            .sort((a, b) => Number(b._source === 'personal-work') - Number(a._source === 'personal-work')));
    }
    return days;
});
const agendaEvents = computed(() => {
    if (!selectedDate.value) return [];
    const day = selectedDate.value;
    const rows = eventsByCalendarDate(allMonthEvents.value, day, day).get(day) ?? [];
    return rows.map((event) => ({
        event, time: calendarAgendaTime(event, day), key: eventKey(event),
        type: personalItemTypes[event._personal_item?.item_type] ?? (isCalendarJob(event) ? 'ジョブ' : '予定'),
    })).sort((a, b) => a.time.localeCompare(b.time));
});

async function showDay(day, trigger) {
    selectionTrigger = trigger ?? document.activeElement;
    selectedDate.value = day;
    await nextTick();
    agenda.value?.focus({ preventScroll: true });
    agenda.value?.scrollIntoView({ block: 'nearest' });
}
function closeDay(restoreFocus = true) {
    selectedDate.value = '';
    if (restoreFocus) selectionTrigger?.focus?.();
    selectionTrigger = null;
}
watch(() => [props.year, props.month, props.ownerKey], () => closeDay(false));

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
    if (addMenu.value) addMenu.value.open = false;
    if (type === 'scheduled') emit('add-scheduled-event', selectedDate.value);
    else props.state.create(selectedDate.value, '', type);
}
function clicked(event) {
    if (event._personal_item) props.state.edit(event._personal_item);
    else emit('event-click', event);
}
</script>

<template>
    <div class="space-y-3">
        <div v-if="personalEnabled" class="flex flex-wrap items-center gap-4 text-sm">
            <label class="flex items-center gap-2"><input v-model="showJobs" type="checkbox" />ジョブも表示</label>
            <label class="flex items-center gap-2"><input v-model="showCompleted" type="checkbox" />完了も表示</label>
        </div>
        <p v-if="error" role="alert" class="rounded bg-red-50 p-3 text-sm text-red-700">{{ error }} <button type="button" class="underline" @click="state.load">再読み込み</button></p>
        <p v-if="loading" class="text-xs text-gray-500">読み込み中…</p>
        <p v-if="data.truncated" class="text-sm text-amber-800">月の個人予定が500件を超え、表示上限に達しています。</p>

        <section v-if="selectedDate" ref="agenda" tabindex="-1" aria-labelledby="calendar-selected-date"
            class="rounded-lg border border-blue-200 bg-white p-3 shadow-sm" @keydown.esc.stop="closeDay()">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="calendar-selected-date" class="font-semibold text-gray-900">{{ selectedDateLabel }}の予定</h3>
                <div class="flex items-center gap-3">
                    <details ref="addMenu">
                        <summary class="cursor-pointer rounded bg-blue-600 px-3 py-1.5 text-sm text-white">＋追加</summary>
                        <div class="mt-2 flex flex-wrap gap-2 text-sm">
                            <button type="button" class="rounded border px-3 py-1.5 hover:bg-blue-50" @click="addItem('scheduled')">会議などの予定</button>
                            <template v-if="personalEnabled">
                                <button v-for="type in ['event', 'memo', 'todo', 'deadline']" :key="type" type="button"
                                    class="rounded border px-3 py-1.5 hover:bg-blue-50" @click="addItem(type)">{{ personalItemTypes[type] }}</button>
                            </template>
                        </div>
                    </details>
                    <button type="button" class="rounded border px-3 py-1.5 text-sm hover:bg-blue-50" @click="closeDay()">閉じる</button>
                </div>
            </div>
            <p v-if="!agendaEvents.length" class="mt-3 text-sm text-gray-500">この日の予定はありません。</p>
            <ul v-else class="mt-2 divide-y">
                <li v-for="{ event, time, type, key } in agendaEvents" :key="key"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                    <span class="min-w-10 text-xs text-gray-600">{{ time }}</span>
                    <span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ type }}</span>
                    <button type="button" class="min-w-0 flex-1 break-words rounded px-2 py-1 text-left text-blue-800 hover:bg-blue-50 focus-visible:bg-blue-50"
                        @click="clicked(event)">{{ event._personal_item?.title ?? event.title }} <span aria-hidden="true">›</span></button>
                    <label class="flex shrink-0 items-center gap-1.5 text-xs text-gray-700">
                        <input type="checkbox" :checked="!isHidden(selectedDate, event) && !jobFiltered(event)" :disabled="jobFiltered(event)"
                            :aria-label="`${event._personal_item?.title ?? event.title}を月間に表示`"
                            @change="setMonthDisplay(event, $event.target.checked)" />{{ jobFiltered(event) ? 'ジョブ表示オフ' : '月間に表示' }}
                    </label>
                </li>
            </ul>
        </section>

        <MonthView :year="year" :month="month" :events-by-date="monthGrid" :selected-date="selectedDate"
            :selectable-range="personalEnabled" expanded @date-click="showDay" @show-day="showDay"
            @range-select="state.create($event.start, $event.end)" @event-click="clicked" />
    </div>
</template>
