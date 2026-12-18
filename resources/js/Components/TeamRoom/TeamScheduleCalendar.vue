<script setup>
import { ref, computed, onMounted, nextTick, watch } from 'vue';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import axios from 'axios';
import { useClerkCalendarStrip } from '@/Components/Clerk/useClerkCalendarStrip';
import { duplicateEventForm, shiftedDuplicateEnd } from '@/Components/Clerk/clerkEventDuplicate';
import { route } from 'ziggy-js';
import TeamWeekPlanner from '@/Components/TeamRoom/TeamWeekPlanner.vue';
import ScheduleColorPanel from '@/Components/Calendar/ScheduleColorPanel.vue';
import { CLERK_EVENT_COLORS, CLERK_EVENT_COLOR_KEYS, CLERK_DEFAULT_COLOR_KEY } from '@/Components/Clerk/clerkEventColors';

// チームルームのスケジュール。Clerk のカレンダー（ClerkScheduleCalendar）と同じ作り・見た目:
// 月のストリップ・祝日（チームの会社の休日カレンダー）・色設定（チームごと）・完了チェック・複製。
const props = defineProps({
    teamId:     { type: Number, required: true },
    authUserId: { type: Number, default: null },
    isSuperAdmin: { type: Boolean, default: false },
});

// ────────────────── データ ──────────────────
// API から取得したイベント (FullCalendar 形式)
const events = ref([]);
const eventError = ref('');
let eventRequest = 0;

async function fetchEvents() {
    const request = ++eventRequest;
    try {
        const res = await axios.get(route('team-rooms.events.index', { team: props.teamId }));
        if (request !== eventRequest) return;
        events.value = res.data;
        eventError.value = '';
    } catch {
        if (request === eventRequest) eventError.value = '予定を読み込めませんでした。もう一度お試しください。';
    }
}

onMounted(fetchEvents);

// ────────────────── 色設定 ──────────────────
const colorPanelOpen = ref(false);
const colorSettings  = ref([]); // [{ color_key, label, sort_order }]

async function fetchColorSettings() {
    try {
        const res = await axios.get(route('team-rooms.calendar.colors.index', { team: props.teamId }));
        colorSettings.value = res.data.colors;
    } catch { /* ignore */ }
}

onMounted(fetchColorSettings);

function colorLabel(colorKey) {
    return colorSettings.value.find(c => c.color_key === colorKey)?.label || '';
}

// ────────────────── ビュー切り替え ──────────────────
const currentView = ref('calendar'); // 'calendar' | 'week-planner'
const calendarRef = ref(null);
const { selectedYear, selectedMonth, years, rangeLabel, holidays, holidayError, selectMonth, thisMonth, moveWeek, refreshSize, fetchHolidays, localKey, options: stripOptions } = useClerkCalendarStrip(calendarRef, { holidaysUrl: () => route('team-rooms.calendar.holidays', { team: props.teamId }) });

function switchView(v) {
    currentView.value = v;
    if (v === 'calendar') {
        refreshSize();
        fetchHolidays();
    }
}

const updateCalendarSize = refreshSize;
defineExpose({ updateCalendarSize, refreshCalendar: updateCalendarSize });

// ────────────────── FullCalendar イベント連携 ──────────────────
watch(events, (evs) => {
    nextTick(() => {
        const api = calendarRef.value?.getApi?.();
        if (!api) return;
        api.removeAllEvents();
        if (evs.length > 0) {
            api.addEventSource(evs.map(e => ({
                id:              String(e.id),
                title:           e.title,
                start:           e.start,
                end:             e.end,
                allDay:          e.allDay ?? e.all_day ?? false,
                editable:        !!e.can_complete,   // 作成者と SuperAdmin だけが動かせる
                extendedProps: {
                    description:  e.description,
                    user_name:    e.user_name,
                    teamEventId:  e.id,
                    colorKey:     e.color_key || CLERK_DEFAULT_COLOR_KEY,
                    completed:    !!e.completed,
                    canComplete:  !!e.can_complete,
                    userName:     e.user_name,
                },
            })));
        }
    });
}, { immediate: true });

// ────────────────── スケジュールパネル ──────────────────
const schedulePanelOpen = ref(false);
const panelSortKey = ref('start');
const panelSortDir = ref('asc');

const panelSortedEvents = computed(() => {
    const dir = panelSortDir.value === 'asc' ? 1 : -1;
    return [...events.value].sort((a, b) => {
        const av = String(a[panelSortKey.value] ?? '').split('T')[0];
        const bv = String(b[panelSortKey.value] ?? '').split('T')[0];
        if (av < bv) return -1 * dir;
        if (av > bv) return  1 * dir;
        return 0;
    });
});

function togglePanelSort(key) {
    if (panelSortKey.value === key) {
        panelSortDir.value = panelSortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        panelSortKey.value = key;
        panelSortDir.value = 'asc';
    }
}

function panelSortIcon(key) {
    if (panelSortKey.value !== key) return '↕';
    return panelSortDir.value === 'asc' ? '▲' : '▼';
}

// ────────────────── パネル編集モード ──────────────────
const panelEditMode = ref(false);
const panelEditRows = ref([]);
const panelSaving   = ref(false);
let   _keySeq       = 0;
let panelOriginalIds = new Set();

function togglePanelEditMode() {
    if (panelEditMode.value) {
        cancelPanelEditMode();
    } else {
        panelOriginalIds = new Set(events.value.map(e => e.id));
        panelEditRows.value = events.value.map(e => ({
            _key:        e.id,
            id:          e.id,
            start_date:  String(e.start ?? '').split('T')[0],
            end_date:    e.end ? (e.allDay ? subOneDayStr(String(e.end)) : String(e.end).split('T')[0]) : '',
            name:        e.title ?? '',
            description: e.description ?? '',
        }));
        panelEditMode.value = true;
    }
}

function cancelPanelEditMode() {
    panelEditMode.value = false;
    panelEditRows.value = [];
}

function addPanelEditRow() {
    panelEditRows.value.push({
        _key:        'new_' + (++_keySeq),
        id:          null,
        start_date:  '',
        end_date:    '',
        name:        '',
        description: '',
    });
}

function removePanelEditRow(idx) {
    panelEditRows.value.splice(idx, 1);
}

async function savePanelEdits() {
    if (panelSaving.value) return;
    panelSaving.value = true;
    const originalIds = panelOriginalIds;
    const editIds     = new Set(panelEditRows.value.filter(r => r.id).map(r => r.id));
    const deletedIds  = [...originalIds].filter(id => !editIds.has(id));
    try {
        for (const id of deletedIds) {
            await axios.delete(route('team-rooms.events.destroy', { team: props.teamId, event: id }));
        }
        for (const row of panelEditRows.value) {
            if (!row.name.trim()) continue;
            const payload = {
                title:       row.name,
                description: row.description || null,
                starts_at:   row.start_date || null,
                ends_at:     row.end_date || row.start_date || null,
                all_day:     true,
            };
            if (row.id) {
                await axios.put(route('team-rooms.events.update', { team: props.teamId, event: row.id }), payload);
            } else {
                await axios.post(route('team-rooms.events.store', { team: props.teamId }), payload);
            }
        }
        panelEditMode.value = false;
        panelEditRows.value = [];
        await fetchEvents();
    } catch {
        alert('保存に失敗しました');
    } finally {
        panelSaving.value = false;
    }
}

// ────────────────── 予定モーダル ──────────────────
const showEventModal   = ref(false);
const eventModalIsEdit = ref(false);
const eventModalIsDuplicate = ref(false);
const eventForm        = ref({ id: null, title: '', description: '', start_date: '', end_date: '', all_day: true, color_key: CLERK_DEFAULT_COLOR_KEY, completed: false, can_complete: true, user_name: '' });
const eventFormSaving  = ref(false);

const getTodayString = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

function openCreateModal(startDate = null, endDate = null) {
    eventModalIsDuplicate.value = false;
    const today = getTodayString();
    eventForm.value = {
        id:          null,
        title:       '',
        description: '',
        start_date:  startDate || today,
        end_date:    endDate || startDate || today,
        all_day:     true,
        color_key:   CLERK_DEFAULT_COLOR_KEY,
        completed:   false,
        can_complete: true,
        user_name:   '',
    };
    eventModalIsEdit.value = false;
    showEventModal.value   = true;
}

function openEditModal(fcEvent) {
    eventModalIsDuplicate.value = false;
    const startStr = fcEvent.startStr ? fcEvent.startStr.split('T')[0] : '';
    let endStr = '';
    if (fcEvent.end) {
        const d = new Date(fcEvent.end);
        if (fcEvent.allDay) d.setDate(d.getDate() - 1);
        endStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }
    const eid = fcEvent.extendedProps?.teamEventId ?? fcEvent.id;
    eventForm.value = {
        id:          eid,
        title:       fcEvent.title ?? '',
        description: fcEvent.extendedProps?.description ?? '',
        start_date:  startStr,
        end_date:    endStr || startStr,
        all_day:     fcEvent.allDay ?? true,
        color_key:   fcEvent.extendedProps?.colorKey || CLERK_DEFAULT_COLOR_KEY,
        completed:   !!fcEvent.extendedProps?.completed,
        start_time:  fcEvent.startStr?.split('T')[1]?.slice(0, 8) || '00:00:00',
        end_time:    fcEvent.endStr?.split('T')[1]?.slice(0, 8) || '00:00:00',
        can_complete: !!fcEvent.extendedProps?.canComplete,
        user_name:   fcEvent.extendedProps?.userName || '',
    };
    eventModalIsEdit.value = true;
    showEventModal.value   = true;
}

function duplicateEvent() {
    eventForm.value = duplicateEventForm(eventForm.value);
    eventModalIsEdit.value = false;
    eventModalIsDuplicate.value = true;
}
watch(() => eventForm.value.start_date, (date, oldDate) => {
    if (eventModalIsDuplicate.value) eventForm.value.end_date = shiftedDuplicateEnd(oldDate, date, eventForm.value.end_date);
});

async function saveEvent() {
    if (eventFormSaving.value) return;
    if (!eventForm.value.title.trim()) { alert('タイトルを入力してください'); return; }
    if (!eventForm.value.start_date)   { alert('開始日を指定してください');    return; }
    eventFormSaving.value = true;
    try {
        const payload = {
            title:       eventForm.value.title,
            description: eventForm.value.description || null,
            starts_at:   eventForm.value.all_day ? eventForm.value.start_date : `${eventForm.value.start_date}T${eventForm.value.start_time || '00:00:00'}`,
            ends_at:     eventForm.value.all_day ? (eventForm.value.end_date || eventForm.value.start_date) : `${eventForm.value.end_date || eventForm.value.start_date}T${eventForm.value.end_time || '00:00:00'}`,
            all_day:     eventForm.value.all_day,
            color_key:   eventForm.value.color_key || null,
        };
        if (eventModalIsEdit.value && eventForm.value.id) {
            await axios.put(route('team-rooms.events.update', { team: props.teamId, event: eventForm.value.id }), payload);
        } else {
            await axios.post(route('team-rooms.events.store', { team: props.teamId }), payload);
        }
        showEventModal.value = false;
        await fetchEvents();
    } catch {
        alert('保存に失敗しました');
    } finally {
        eventFormSaving.value = false;
    }
}

async function deleteEvent() {
    if (!eventForm.value.id) return;
    if (!confirm('この予定を削除しますか？')) return;
    eventFormSaving.value = true;
    try {
        await axios.delete(route('team-rooms.events.destroy', { team: props.teamId, event: eventForm.value.id }));
        showEventModal.value = false;
        await fetchEvents();
    } catch {
        alert('削除に失敗しました');
    } finally {
        eventFormSaving.value = false;
    }
}

async function toggleComplete() {
    if (!eventForm.value.id) return;
    eventFormSaving.value = true;
    try {
        const res = await axios.patch(route('team-rooms.events.complete', { team: props.teamId, event: eventForm.value.id }));
        eventForm.value.completed = res.data.completed;
        await fetchEvents();
    } catch {
        alert('完了状態の更新に失敗しました');
    } finally {
        eventFormSaving.value = false;
    }
}

// ────────────────── ホバーポップアップ ──────────────────
const hoverPopup = ref({ show: false, x: 0, y: 0, title: '', startDate: '', endDate: '', description: '' });

// ────────────────── ドラッグ＆ドロップ / リサイズ ──────────────────
const fmtLocal = (d) => {
    if (!d) return null;
    const yyyy = d.getFullYear();
    const mm   = String(d.getMonth() + 1).padStart(2, '0');
    const dd   = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
};

async function handleEventDrop(info) {
    const ev  = info.event;
    const eid = ev.extendedProps?.teamEventId ?? ev.id;
    const newStart = ev.start ? fmtLocal(ev.start) : null;
    let newEnd = null;
    if (ev.end) {
        const d = new Date(ev.end);
        d.setDate(d.getDate() - 1);
        newEnd = fmtLocal(d);
    }
    try {
        await axios.put(route('team-rooms.events.update', { team: props.teamId, event: eid }), {
            title:     ev.title,
            starts_at: newStart,
            ends_at:   newEnd || newStart,
            all_day:   true,
        });
        await fetchEvents();
    } catch {
        alert('移動の保存に失敗しました');
        info.revert();
    }
}

async function handleEventResize(info) {
    const ev  = info.event;
    const eid = ev.extendedProps?.teamEventId ?? ev.id;
    const newStart = ev.start ? fmtLocal(ev.start) : null;
    let newEnd = null;
    if (ev.end) {
        const d = new Date(ev.end);
        if (ev.allDay) d.setDate(d.getDate() - 1);
        newEnd = fmtLocal(d);
    }
    try {
        await axios.put(route('team-rooms.events.update', { team: props.teamId, event: eid }), {
            title:     ev.title,
            starts_at: newStart,
            ends_at:   newEnd || newStart,
            all_day:   true,
        });
        await fetchEvents();
    } catch {
        alert('予定の更新に失敗しました');
        info.revert();
    }
}

// 日付選択 (allDay end は exclusive → -1日)
const subOneDayStr = (dateStr) => {
    if (!dateStr) return null;
    const s = String(dateStr).split('T')[0];
    const [y, m, d] = s.split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    dt.setDate(dt.getDate() - 1);
    return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
};

// ────────────────── CSV ──────────────────
function handleCsvExport() {
    window.location.href = route('team-rooms.events.csv_export', { team: props.teamId });
}

const showCsvImportModal = ref(false);
const csvImportFile      = ref(null);
const csvImportErrors    = ref([]);
const csvImportLoading   = ref(false);

function openCsvImportModal() {
    csvImportFile.value   = null;
    csvImportErrors.value = [];
    showCsvImportModal.value = true;
}

function onCsvFileChange(e) {
    csvImportFile.value   = e.target.files[0] ?? null;
    csvImportErrors.value = [];
}

async function submitCsvImport() {
    if (!csvImportFile.value) { alert('CSVファイルを選択してください'); return; }
    csvImportLoading.value = true;
    csvImportErrors.value  = [];
    try {
        const formData = new FormData();
        formData.append('file', csvImportFile.value);
        const res = await axios.post(
            route('team-rooms.events.csv_import', { team: props.teamId }),
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } },
        );
        const created = res.data.created ?? 0;
        showCsvImportModal.value = false;
        alert(`${created}件の予定をインポートしました`);
        await fetchEvents();
    } catch (e) {
        if (e.response?.data?.errors) {
            csvImportErrors.value = e.response.data.errors;
        } else {
            alert('インポートに失敗しました');
        }
    } finally {
        csvImportLoading.value = false;
    }
}

// ────────────────── FullCalendar オプション ──────────────────
const calendarOptions = {
    plugins: [dayGridPlugin, interactionPlugin],
    ...stripOptions,
    locale: 'ja',
    selectable: true,
    weekText: '週',
    dayHeaderFormat: { weekday: 'short' },
    editable: true,
    eventDurationEditable: true,
    eventResizableFromStart: true,
    eventDrop: handleEventDrop,
    eventResize: handleEventResize,
    eventDidMount(info) {
        try {
            const ext   = info.event.extendedProps || {};
            const color = CLERK_EVENT_COLORS[ext.colorKey] || CLERK_EVENT_COLORS[CLERK_DEFAULT_COLOR_KEY];
            info.el.style.backgroundColor = color.hex;
            info.el.style.borderColor     = color.hex;
            info.el.style.color           = color.text;
            const mainEl = info.el.querySelector('.fc-event-main');
            if (mainEl) mainEl.style.color = color.text;
            if (ext.completed) {
                info.el.style.opacity = '0.45';
                if (mainEl) mainEl.style.textDecoration = 'line-through';
            }
        } catch { /* ignore */ }
    },
    eventMouseEnter(info) {
        const ev  = info.event;
        const ext = ev.extendedProps || {};
        const startStr = ev.startStr ? ev.startStr.split('T')[0] : '';
        let endDate = '';
        if (ev.end) {
            const d = new Date(ev.end);
            d.setDate(d.getDate() - 1);
            endDate = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        }
        const mx = info.jsEvent ? info.jsEvent.clientX : info.el.getBoundingClientRect().left;
        const my = info.jsEvent ? info.jsEvent.clientY : info.el.getBoundingClientRect().bottom;
        hoverPopup.value = {
            show: true,
            x: Math.min(mx + 12, window.innerWidth - 290),
            y: Math.min(my + 16, window.innerHeight - 120),
            title:       ev.title,
            startDate:   startStr,
            endDate,
            description: ext.description || '',
        };
    },
    eventMouseLeave() {
        hoverPopup.value.show = false;
    },
    eventClick(info) {
        openEditModal(info.event);
    },
    select(selectInfo) {
        const start = selectInfo.startStr.split('T')[0];
        const end   = selectInfo.endStr ? subOneDayStr(selectInfo.endStr.split('T')[0]) : start;
        openCreateModal(start, end);
    },
};
</script>

<template>
    <div>
        <!-- ── ボタンバー ── -->
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button
                @click="switchView('calendar')"
                :class="currentView === 'calendar' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                class="rounded px-3 py-1.5 text-sm font-medium"
            >連続カレンダー</button>
            <button
                @click="switchView('week-planner')"
                :class="currentView === 'week-planner' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                class="rounded px-3 py-1.5 text-sm font-medium"
            >週間プランナー</button>
            <span class="mx-1 text-gray-300">|</span>
            <button
                @click="openCreateModal()"
                class="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
            >予定作成</button>
            <button
                @click="schedulePanelOpen = !schedulePanelOpen"
                :class="schedulePanelOpen ? 'bg-indigo-700 text-white' : 'bg-indigo-100 text-indigo-800 hover:bg-indigo-200'"
                class="rounded px-4 py-2 text-sm font-medium"
            >スケジュール</button>
            <button
                @click="handleCsvExport"
                class="rounded border border-green-600 px-4 py-2 text-sm font-medium text-green-700 hover:bg-green-50"
            >CSV出力</button>
            <button
                @click="openCsvImportModal"
                class="rounded border border-indigo-600 px-4 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50"
            >CSV取込</button>
            <button
                @click="colorPanelOpen = !colorPanelOpen"
                :class="colorPanelOpen ? 'bg-gray-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                class="ml-auto rounded px-4 py-2 text-sm font-medium"
            >色設定</button>
        </div>

        <!-- ── 色設定パネル ── -->
        <ScheduleColorPanel
            v-model:open="colorPanelOpen"
            :colors-url="route('team-rooms.calendar.colors.index', { team: teamId })"
            :update-url="(colorKey) => route('team-rooms.calendar.colors.update', { team: teamId, colorKey })"
            :reorder-url="route('team-rooms.calendar.colors.reorder', { team: teamId })"
            :can-edit="true"
            @colors-updated="(v) => colorSettings = v"
        />

        <!-- ── スケジュールパネル ── -->
        <div v-if="schedulePanelOpen" class="mb-4 rounded border border-gray-200 bg-gray-50 p-4">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h3 class="font-semibold text-gray-800">スケジュール一覧</h3>
                <div class="ml-2 flex flex-wrap gap-2">
                    <button
                        type="button"
                        :class="panelEditMode
                            ? 'rounded border border-gray-400 bg-gray-600 px-3 py-1 text-xs font-medium text-white hover:bg-gray-700'
                            : 'rounded border border-gray-300 px-3 py-1 text-xs font-medium text-gray-600 hover:bg-gray-50'"
                        @click="togglePanelEditMode"
                    >{{ panelEditMode ? '編集モードを終了' : '編集モード' }}</button>
                    <button v-if="!panelEditMode" type="button"
                        class="rounded border border-green-600 px-3 py-1 text-xs font-medium text-green-700 hover:bg-green-50"
                        @click="handleCsvExport"
                    >CSV出力</button>
                    <button v-if="!panelEditMode" type="button"
                        class="rounded border border-indigo-500 px-3 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50"
                        @click="openCsvImportModal"
                    >CSV取込</button>
                </div>
            </div>

            <!-- 閲覧モード -->
            <template v-if="!panelEditMode">
                <div class="overflow-x-auto">
                    <table class="min-w-full border text-sm">
                        <thead>
                            <tr class="bg-gray-100">
                                <th class="border px-2 py-1.5 text-xs font-medium text-gray-500">色</th>
                                <th class="cursor-pointer select-none border px-3 py-1.5 text-left text-xs font-medium text-gray-500 hover:bg-gray-200"
                                    @click="togglePanelSort('start')">開始日 <span class="ml-0.5">{{ panelSortIcon('start') }}</span></th>
                                <th class="cursor-pointer select-none border px-3 py-1.5 text-left text-xs font-medium text-gray-500 hover:bg-gray-200"
                                    @click="togglePanelSort('end')">終了日 <span class="ml-0.5">{{ panelSortIcon('end') }}</span></th>
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">タイトル</th>
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">内容</th>
                                <th class="border px-2 py-1.5 text-xs font-medium text-gray-500">状態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in panelSortedEvents" :key="e.id" class="hover:bg-white" :class="e.completed ? 'opacity-50' : ''">
                                <td class="border px-2 py-2 text-center">
                                    <span
                                        :class="[CLERK_EVENT_COLORS[e.color_key || 'indigo']?.swatch, 'inline-block h-3 w-3 rounded-full']"
                                        :title="colorLabel(e.color_key)"
                                    ></span>
                                </td>
                                <td class="border px-3 py-2 text-gray-700">{{ e.start ? String(e.start).split('T')[0] : '-' }}</td>
                                <td class="border px-3 py-2 text-gray-700">{{ e.end ? (e.allDay ? subOneDayStr(String(e.end)) : String(e.end).split('T')[0]) : '-' }}</td>
                                <td class="border px-3 py-2 font-medium text-gray-900" :class="e.completed ? 'line-through' : ''">{{ e.title || '-' }}</td>
                                <td class="border px-3 py-2 text-gray-600">{{ e.description ? String(e.description).slice(0, 40) : '' }}</td>
                                <td class="border px-2 py-2 text-center text-xs" :class="e.completed ? 'text-gray-400' : 'text-indigo-600'">{{ e.completed ? '済' : '未' }}</td>
                            </tr>
                            <tr v-if="events.length === 0">
                                <td colspan="6" class="border px-3 py-4 text-center text-xs text-gray-400">予定未登録</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <!-- 編集モード -->
            <template v-else>
                <div class="overflow-x-auto">
                    <table class="min-w-full border text-sm">
                        <thead>
                            <tr class="bg-gray-100">
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">開始日</th>
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">終了日</th>
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">タイトル</th>
                                <th class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">内容</th>
                                <th class="border px-2 py-1.5 text-xs font-medium text-gray-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in panelEditRows" :key="row._key" class="bg-white">
                                <td class="border px-2 py-1.5">
                                    <input type="date" v-model="row.start_date"
                                        class="w-36 rounded border border-gray-300 px-2 py-1 text-sm focus:border-indigo-400 focus:outline-none" />
                                </td>
                                <td class="border px-2 py-1.5">
                                    <input type="date" v-model="row.end_date"
                                        class="w-36 rounded border border-gray-300 px-2 py-1 text-sm focus:border-indigo-400 focus:outline-none" />
                                </td>
                                <td class="border px-2 py-1.5">
                                    <input type="text" v-model="row.name" placeholder="タイトル"
                                        class="w-full min-w-32 rounded border border-gray-300 px-2 py-1 text-sm focus:border-indigo-400 focus:outline-none" />
                                </td>
                                <td class="border px-2 py-1.5">
                                    <input type="text" v-model="row.description" placeholder="内容（任意）"
                                        class="w-full min-w-40 rounded border border-gray-300 px-2 py-1 text-sm focus:border-indigo-400 focus:outline-none" />
                                </td>
                                <td class="border px-2 py-1.5 text-center">
                                    <button type="button"
                                        class="rounded px-2 py-0.5 text-xs text-red-500 hover:bg-red-50 hover:text-red-700"
                                        @click="removePanelEditRow(idx)">×</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button type="button"
                    class="mt-2 rounded border border-dashed border-gray-300 px-4 py-1.5 text-xs text-gray-500 hover:border-indigo-300 hover:text-indigo-600"
                    @click="addPanelEditRow">＋ 行を追加</button>
                <div class="mt-3 flex gap-2">
                    <button type="button" :disabled="panelSaving"
                        class="rounded bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                        @click="savePanelEdits">{{ panelSaving ? '保存中…' : '保存' }}</button>
                    <button type="button" :disabled="panelSaving"
                        class="rounded bg-gray-100 px-4 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-200 disabled:opacity-50"
                        @click="cancelPanelEditMode">キャンセル</button>
                </div>
            </template>
        </div>

        <div v-show="currentView === 'calendar'" class="team-year-strip">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <label for="team-calendar-year" class="sr-only">年</label>
                <select id="team-calendar-year" v-model.number="selectedYear" class="rounded border-gray-300 text-sm" @change="selectMonth">
                    <option v-for="year in years" :key="year" :value="year">{{ year }}年</option>
                </select>
                <label for="team-calendar-month" class="sr-only">月</label>
                <select id="team-calendar-month" v-model.number="selectedMonth" class="rounded border-gray-300 text-sm" @change="selectMonth">
                    <option v-for="month in 12" :key="month" :value="month">{{ month }}月</option>
                </select>
                <button type="button" class="rounded bg-gray-100 px-3 py-2 text-sm hover:bg-gray-200" @click="thisMonth">今月</button>
                <button type="button" class="rounded bg-gray-100 px-3 py-2 text-sm hover:bg-gray-200" @click="moveWeek(-7)">前の週</button>
                <button type="button" class="rounded bg-gray-100 px-3 py-2 text-sm hover:bg-gray-200" @click="moveWeek(7)">次の週</button>
                <span class="text-xs text-gray-500">{{ rangeLabel }}</span>
            </div>
            <p class="mb-2 text-xs text-gray-500">上下にスクロールして続きの週を表示できます。</p>
            <p v-if="eventError" role="alert" class="mb-2 text-sm text-red-600">{{ eventError }} <button class="underline" @click="fetchEvents">再読み込み</button></p>
            <p v-if="holidayError" role="alert" class="mb-2 text-sm text-red-600">{{ holidayError }} <button class="underline" @click="fetchHolidays">再読み込み</button></p>
            <FullCalendar ref="calendarRef" :options="calendarOptions">
                <template #dayCellContent="{ date }">
                    <span class="team-date-number">{{ date.getMonth() + 1 }}/{{ date.getDate() }}</span>
                    <span class="team-holiday-name" :title="holidays[localKey(date)] || ''">{{ holidays[localKey(date)] || '\u00a0' }}</span>
                </template>
            </FullCalendar>
        </div>

        <!-- 週間プランナー -->
        <TeamWeekPlanner
            v-if="currentView === 'week-planner'"
            :team-id="teamId"
            :events="events"
            :auth-user-id="authUserId"
            :is-super-admin="isSuperAdmin"
        />

        <!-- ホバーポップアップ -->
        <Teleport to="body">
            <div
                v-if="hoverPopup.show"
                class="pointer-events-none fixed z-[9999] max-w-xs rounded-lg border border-gray-200 bg-white p-3 text-sm shadow-lg"
                :style="{ left: hoverPopup.x + 'px', top: hoverPopup.y + 'px' }"
            >
                <div class="mb-1 font-bold text-gray-800">{{ hoverPopup.title }}</div>
                <div class="mb-1 text-xs text-gray-500">
                    {{ hoverPopup.startDate }}
                    <template v-if="hoverPopup.endDate && hoverPopup.endDate !== hoverPopup.startDate"> 〜 {{ hoverPopup.endDate }}</template>
                </div>
                <div v-if="hoverPopup.description" class="whitespace-pre-wrap text-gray-700">{{ hoverPopup.description }}</div>
            </div>
        </Teleport>

        <!-- 予定モーダル（作成・編集） -->
        <div v-if="showEventModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-lg">
                <h2 class="mb-4 text-lg font-bold">{{ eventModalIsDuplicate ? '予定を複製' : eventModalIsEdit ? '予定詳細' : '予定作成' }}</h2>
                <p v-if="eventModalIsDuplicate" class="mb-3 text-sm text-purple-700">日付を変更して保存すると、新しい予定を作成します。</p>
                <p v-if="eventModalIsEdit && !eventForm.can_complete" class="mb-3 rounded bg-gray-100 p-2 text-xs text-gray-600">{{ eventForm.user_name ? eventForm.user_name + 'さん' : '他の人' }}が作成した予定です。編集・削除・完了にできるのは、作成者だけです（複製は、できます）。</p>
                <div class="mb-2">
                    <label class="block text-sm font-medium">タイトル</label>
                    <input type="text" v-model="eventForm.title" class="w-full rounded border p-2 focus:border-indigo-400 focus:outline-none" />
                </div>
                <div class="mb-2">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-sm font-medium">開始日</label>
                            <input type="date" v-model="eventForm.start_date" class="w-full rounded border p-2" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium">終了日</label>
                            <input type="date" v-model="eventForm.end_date" :min="eventForm.start_date" class="w-full rounded border p-2" />
                        </div>
                    </div>
                </div>
                <div v-if="!eventForm.all_day" class="mb-2 grid grid-cols-2 gap-2">
                    <label class="text-sm">開始時刻<input v-model="eventForm.start_time" type="time" step="1" class="w-full rounded border p-2" /></label>
                    <label class="text-sm">終了時刻<input v-model="eventForm.end_time" type="time" step="1" class="w-full rounded border p-2" /></label>
                </div>
                <div class="mb-2">
                    <label class="block text-sm font-medium">内容</label>
                    <textarea v-model="eventForm.description" class="w-full rounded border p-2 focus:border-indigo-400 focus:outline-none" rows="4"></textarea>
                </div>
                <div class="mb-2">
                    <label class="mb-1 block text-sm font-medium">色</label>
                    <div class="flex flex-wrap gap-x-2 gap-y-1">
                        <div
                            v-for="key in CLERK_EVENT_COLOR_KEYS"
                            :key="key"
                            class="flex flex-col items-center gap-0.5"
                        >
                            <button
                                type="button"
                                :title="colorLabel(key) || key"
                                :class="[
                                    CLERK_EVENT_COLORS[key].swatch,
                                    'h-6 w-6 rounded-full border-2 transition-transform hover:scale-110',
                                    eventForm.color_key === key ? 'border-gray-700 scale-110' : 'border-white',
                                ]"
                                @click="eventForm.color_key = key"
                            />
                            <span
                                v-if="colorLabel(key)"
                                :title="colorLabel(key)"
                                class="max-w-[2.6rem] truncate text-center text-[9px] leading-none text-gray-500"
                            >{{ colorLabel(key) }}</span>
                        </div>
                    </div>
                </div>
                <div v-if="eventModalIsEdit" class="mb-2 text-sm">
                    <span class="font-medium">状態:</span>
                    <span :class="eventForm.completed ? 'text-gray-400' : 'text-indigo-600 font-semibold'">{{ eventForm.completed ? '完了' : '未完了' }}</span>
                </div>
                <div class="mt-4 flex flex-wrap justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        <button v-if="eventModalIsEdit" type="button" :disabled="eventFormSaving" class="rounded border border-purple-400 px-3 py-2 text-sm font-medium text-purple-700 hover:bg-purple-50 disabled:opacity-50" @click="duplicateEvent">複製</button>
                        <button v-if="eventModalIsEdit && eventForm.can_complete" type="button" @click="deleteEvent"
                            :disabled="eventFormSaving"
                            class="rounded bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50">削除</button>
                        <button v-if="eventModalIsEdit && eventForm.can_complete" type="button" @click="toggleComplete"
                            :disabled="eventFormSaving"
                            class="rounded border border-gray-400 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50">{{ eventForm.completed ? '完了を取り消す' : '完了にする' }}</button>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="showEventModal = false"
                            class="rounded bg-gray-300 px-4 py-2 text-sm font-medium">キャンセル</button>
                        <button v-if="!eventModalIsEdit || eventForm.can_complete" type="button" @click="saveEvent"
                            :disabled="eventFormSaving"
                            class="rounded bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50">{{ eventFormSaving ? '保存中...' : '保存' }}</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- CSV インポートモーダル -->
        <div v-if="showCsvImportModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-lg">
                <h2 class="mb-4 text-lg font-bold">CSVインポート</h2>
                <div class="mb-4 rounded bg-gray-50 p-3 text-sm text-gray-600">
                    <p class="mb-1 font-medium">CSVファイルのフォーマット（1行目はヘッダー行）：</p>
                    <code class="block rounded bg-gray-100 p-2 text-xs">タイトル,開始日(YYYY-MM-DD),終了日(YYYY-MM-DD),内容</code>
                    <p class="mt-1 text-xs text-gray-500">※ 終了日・内容は省略可</p>
                </div>
                <div class="mb-4">
                    <label class="mb-1 block text-sm font-medium">CSVファイルを選択</label>
                    <input type="file" accept=".csv,text/csv" @change="onCsvFileChange"
                        class="block w-full text-sm text-gray-500 file:mr-4 file:rounded file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:text-indigo-700" />
                </div>
                <div v-if="csvImportErrors.length > 0" class="mb-4 rounded border border-red-300 bg-red-50 p-3">
                    <p class="mb-1 text-sm font-medium text-red-700">エラーがあります：</p>
                    <ul class="list-disc pl-4 text-sm text-red-600">
                        <li v-for="err in csvImportErrors" :key="err">{{ err }}</li>
                    </ul>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" @click="showCsvImportModal = false"
                        class="rounded bg-gray-300 px-4 py-2 text-sm font-medium">キャンセル</button>
                    <button type="button" @click="submitCsvImport" :disabled="csvImportLoading"
                        class="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">{{ csvImportLoading ? '取込中...' : 'インポート実行' }}</button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.team-year-strip :deep(.fc-scrollgrid-sync-table) { height: auto !important; }
.team-year-strip :deep(.fc-daygrid-day-frame) { height: 118px; min-height: 118px !important; }
.team-year-strip :deep(.fc-daygrid-day-top) { height: 38px; overflow: hidden; }
.team-year-strip :deep(.fc-daygrid-day-number) { display: block; width: 100%; min-width: 0; padding: 2px 4px; }
.team-date-number { display: block; text-align: right; font-size: 12px; line-height: 16px; }
.team-holiday-name { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 10px; line-height: 16px; text-align: right; }
.team-year-strip :deep(.fc-day-other .fc-daygrid-day-top) { opacity: 1; }
.team-year-strip :deep(.clerk-saturday) { background-color: #eff6ff; }
.team-year-strip :deep(.clerk-saturday .fc-daygrid-day-number),
.team-year-strip :deep(.clerk-saturday .fc-col-header-cell-cushion) { color: #2563eb; }
.team-year-strip :deep(.clerk-holiday) { background-color: #fef2f2; }
.team-year-strip :deep(.clerk-holiday .fc-daygrid-day-number),
.team-year-strip :deep(.clerk-holiday .fc-col-header-cell-cushion) { color: #dc2626; }
.team-year-strip :deep(.fc-day-today) { background-color: inherit; }
.team-year-strip :deep(.fc-day-today.clerk-holiday) { background-color: #fef2f2; }
.team-year-strip :deep(.fc-day-today.clerk-saturday) { background-color: #eff6ff; }
.team-year-strip :deep(.fc-day-today .fc-daygrid-day-frame) { box-shadow: inset 0 0 0 2px #9333ea; }
.team-year-strip :deep(.fc-daygrid-event) { font-size: 11px; line-height: 16px; }
.team-year-strip :deep(.fc-daygrid-event .fc-event-title) { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.team-year-strip :deep(.fc-scroller) { overscroll-behavior-y: contain; }
</style>
