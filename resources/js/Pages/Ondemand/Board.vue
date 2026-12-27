<script setup>
import TicketDetail from '@/Components/Ondemand/TicketDetail.vue';
import TicketRegister from '@/Components/Ondemand/TicketRegister.vue';
import { CARD_COLORS, COLUMNS, parseToYMD, shortDate, ymd } from '@/Components/Ondemand/schedule';
import AppLayout from '@/layouts/AppLayout.vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';
import { searchKey } from './search';

const props = defineProps({
    tickets: { type: Array, default: () => [] },
    statuses: { type: Object, default: () => ({}) },
    canManage: { type: Boolean, default: false },
    workers: { type: Array, default: () => [] },
    colorAssignments: { type: Array, default: () => [] },
});

const local = ref(props.tickets.map((t) => ({ ...t })));
watch(() => props.tickets, (list) => { local.value = list.map((t) => ({ ...t })); });

const open = ref(new Set(COLUMNS.map((c) => c.key)));
function toggleColumn(key) {
    const next = new Set(open.value);
    next.has(key) ? next.delete(key) : next.add(key);
    open.value = next;
}

const boardSearch = ref('');
const controls = ref(Object.fromEntries(COLUMNS.map((c) => [c.key, {
    order: 'asc', dateFilter: '', dateRaw: '', search: '',
    dateField: localStorage.getItem(`ondemand_board_date_field_${c.key}`) ?? 'submission_date',
}])));

function setDateField(key, field) {
    Object.assign(controls.value[key], { dateField: field, dateFilter: '', dateRaw: '' });
    localStorage.setItem(`ondemand_board_date_field_${key}`, field);
}
function onCalendar(key, value) {
    if (!value) return;
    const [, m, d] = value.split('-');
    Object.assign(controls.value[key], { dateFilter: value, dateRaw: `${Number(m)}/${Number(d)}` });
}

const byStatus = computed(() => {
    const q = searchKey(boardSearch.value);
    const map = Object.fromEntries(COLUMNS.map((c) => [c.key, []]));
    for (const t of local.value) {
        if (!map[t.status]) continue;
        if (q && ![t.jobcode, t.client_name, t.sales_rep, t.title, t.worker?.name].some((v) => v && searchKey(v).includes(q))) continue;
        map[t.status].push(t);
    }
    return map;
});

const matches = (t, q) => [t.jobcode, t.title, t.client_name].some((v) => v && searchKey(v).includes(q));
const compare = (field, dir) => (a, b) => {
    const va = (field.endsWith('_date') ? ymd(a[field]) : a[field]) || '9999';
    const vb = (field.endsWith('_date') ? ymd(b[field]) : b[field]) || '9999';
    return va === vb ? 0 : (va < vb ? -1 : 1) * (dir === 'asc' ? 1 : -1);
};

function columnList(key) {
    const c = controls.value[key];
    const q = searchKey(c.search);
    return byStatus.value[key]
        .filter((t) => !c.dateFilter || ymd(t[c.dateField]) === c.dateFilter)
        .filter((t) => !q || matches(t, q))
        .sort(compare(c.dateField, c.order));
}

// 入稿予定の列のリスト表示
const listView = ref(localStorage.getItem('ondemand_board_scheduled_view') === 'list');
function setListView(value) {
    listView.value = value;
    localStorage.setItem('ondemand_board_scheduled_view', value ? 'list' : 'card');
}
const listSort = ref({ field: 'submission_date', dir: 'asc' });
const sortBy = (field) => {
    listSort.value = { field, dir: listSort.value.field === field && listSort.value.dir === 'asc' ? 'desc' : 'asc' };
};
const listTickets = computed(() => {
    const q = searchKey(controls.value.scheduled.search);
    return byStatus.value.scheduled.filter((t) => !q || matches(t, q)).sort(compare(listSort.value.field, listSort.value.dir));
});
const LIST_HEADS = [
    { field: 'jobcode', label: '伝票番号' }, { field: 'client_name', label: 'クライアント' }, { field: 'title', label: '案件名' },
    { field: 'sales_rep', label: '担当営業' }, { field: 'submission_date', label: '入稿日' }, { field: 'delivery_date', label: '納品日' },
];

// ドラッグで列を移す
const dragged = ref(null);
const over = ref(null);
function drop(key) {
    const t = dragged.value;
    dragged.value = null;
    over.value = null;
    if (!props.canManage || !t || t.status === key) return;
    const before = t.status;
    t.status = key;
    axios.patch(route('ondemand.tickets.patch', { ticket: t.id }), { status: key }).catch(() => {
        t.status = before;
        alert('移動できませんでした。画面を開き直してください。');
    });
}

// 納品済みの削除モード
const deleteMode = ref(false);
const selected = ref(new Set());
const picking = (key) => props.canManage && deleteMode.value && key === 'delivered';
function toggleDeleteMode() {
    deleteMode.value = !deleteMode.value;
    selected.value = new Set();
}
function toggleSelect(id) {
    const next = new Set(selected.value);
    next.has(id) ? next.delete(id) : next.add(id);
    selected.value = next;
}
async function executeDelete() {
    if (!confirm(`${selected.value.size}件の伝票を納品済みの列から削除します。\nデータは伝票一覧に残りますが、画像は削除されます。\nよろしいですか？`)) return;
    let failed = 0;
    for (const id of selected.value) {
        try {
            await axios.patch(route('ondemand.tickets.archive', { ticket: id }));
            local.value = local.value.filter((t) => t.id !== id);
        } catch {
            failed++;
        }
    }
    toggleDeleteMode();
    if (failed) alert(`${failed}件は削除できませんでした。`);
}

const detailId = ref(null);
const detail = computed(() => local.value.find((t) => t.id === detailId.value) ?? null);
const onChanged = (fields) => Object.assign(local.value.find((t) => t.id === fields.id) ?? {}, fields);
const onRemoved = (id) => {
    detailId.value = null;
    local.value = local.value.filter((t) => t.id !== id);
};
const showRegister = ref(false);
const color = (t) => CARD_COLORS[t.card_color] ?? CARD_COLORS.indigo;
</script>

<template>
    <AppLayout title="スケジュールボード">
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">
                    スケジュールボード<span v-if="!canManage" class="ml-2 text-xs font-normal text-gray-500">（閲覧のみ）</span>
                </h2>
                <div class="flex items-center gap-1">
                    <input v-model="boardSearch" type="search" placeholder="番号・案件名・担当など" class="w-52 rounded border-gray-300 py-1.5 text-sm" />
                </div>
                <button v-if="canManage" type="button" class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-800" @click="showRegister = true">＋ 伝票登録</button>
                <span v-else />
            </div>
        </template>

        <div style="width: 100vw; margin-left: calc(-50vw + 50%); padding-left: 1.5rem; padding-right: 1.5rem; box-sizing: border-box">
            <div class="flex gap-2 overflow-x-auto" style="height: calc(100vh - 200px); min-height: 420px">
                <div
                    v-for="col in COLUMNS" :key="col.key"
                    class="flex flex-col overflow-hidden rounded-xl border-2"
                    :class="[col.color, open.has(col.key) ? 'min-w-[16rem] flex-1' : 'w-11 shrink-0', over === col.key ? 'ring-2 ring-cyan-500 ring-offset-1' : '']"
                    @dragover.prevent="dragged && (over = col.key)" @dragleave="over = null" @drop="drop(col.key)"
                >
                    <div v-if="!open.has(col.key)" class="flex h-full cursor-pointer select-none flex-col items-center py-3" :class="col.header" @click="toggleColumn(col.key)">
                        <span class="text-xs font-bold" :class="col.barText">▶</span>
                        <span class="mt-2 text-xs font-semibold leading-none" :class="col.barText" style="writing-mode: vertical-rl">{{ col.label }}</span>
                        <span class="mt-2 min-w-[1.6rem] rounded bg-white/80 px-1 py-0.5 text-center text-[11px] font-semibold">{{ byStatus[col.key].length }}</span>
                    </div>

                    <template v-else>
                        <div class="flex shrink-0 flex-wrap items-center gap-2 px-4 py-3" :class="col.header">
                            <span class="text-base font-semibold">{{ col.label }}</span>
                            <span class="rounded-full bg-white/60 px-2 py-0.5 text-xs font-medium">{{ byStatus[col.key].length }}</span>
                            <span class="ml-auto" />
                            <template v-if="canManage && col.key === 'delivered'">
                                <button type="button" class="rounded px-3 py-1 text-xs font-semibold" :class="deleteMode ? 'bg-red-600 text-white' : 'bg-white/70 text-red-700'" @click="toggleDeleteMode">{{ deleteMode ? '削除モード終了' : '削除モード' }}</button>
                                <button v-if="deleteMode" type="button" class="rounded bg-white/70 px-3 py-1 text-xs font-semibold text-gray-700" @click="selected = new Set(columnList('delivered').map((t) => t.id))">全件チェック</button>
                                <button v-if="deleteMode && selected.size" type="button" class="rounded bg-red-700 px-3 py-1 text-xs font-semibold text-white" @click="executeDelete">削除（{{ selected.size }}件）</button>
                            </template>
                            <button type="button" class="rounded px-2 py-0.5 text-xs hover:bg-white/50" title="折りたたむ" @click="toggleColumn(col.key)">◀</button>
                        </div>

                        <div v-if="col.key === 'scheduled'" class="flex shrink-0 border-b bg-white/70">
                            <button type="button" class="flex-1 py-1.5 text-xs font-semibold" :class="!listView ? 'bg-purple-200 text-purple-900' : 'text-gray-500'" @click="setListView(false)">カード</button>
                            <button type="button" class="flex-1 py-1.5 text-xs font-semibold" :class="listView ? 'bg-purple-200 text-purple-900' : 'text-gray-500'" @click="setListView(true)">リスト</button>
                        </div>

                        <div class="shrink-0 border-b bg-white/70 px-3 py-1.5">
                            <input v-model="controls[col.key].search" type="search" placeholder="伝票番号・案件名で絞込" class="w-full rounded border-gray-300 px-2 py-0.5 text-xs" />
                        </div>

                        <div v-if="!(col.key === 'scheduled' && listView)" class="flex shrink-0 flex-wrap items-center gap-2 border-b bg-white/70 px-3 py-1.5 text-xs text-gray-700">
                            <label v-for="f in [['submission_date', '入稿日'], ['delivery_date', '納品日']]" :key="f[0]" class="flex cursor-pointer items-center gap-0.5">
                                <input type="radio" :name="`date_field_${col.key}`" :checked="controls[col.key].dateField === f[0]" class="text-cyan-600" @change="setDateField(col.key, f[0])" />{{ f[1] }}
                            </label>
                            <button v-for="o in [['asc', '↑ 昇順'], ['desc', '↓ 降順']]" :key="o[0]" type="button" class="rounded px-2 py-0.5 font-semibold" :class="controls[col.key].order === o[0] ? 'bg-cyan-600 text-white' : 'border border-gray-300 text-gray-600'" @click="controls[col.key].order = o[0]">{{ o[1] }}</button>
                            <input v-model="controls[col.key].dateRaw" type="text" placeholder="MM/DD" maxlength="5" class="w-20 rounded border-gray-300 px-1.5 py-0.5 text-xs" @change="controls[col.key].dateFilter = parseToYMD(controls[col.key].dateRaw)" />
                            <div class="relative">
                                <button type="button" class="rounded border border-gray-300 px-1.5 py-0.5 text-sm" title="カレンダーから選択">🗓</button>
                                <input type="date" :value="controls[col.key].dateFilter" class="absolute inset-0 w-full cursor-pointer opacity-0" tabindex="-1" @change="onCalendar(col.key, $event.target.value)" />
                            </div>
                            <button v-if="controls[col.key].dateRaw" type="button" class="rounded bg-gray-200 px-1.5 py-0.5" @click="Object.assign(controls[col.key], { dateFilter: '', dateRaw: '' })">✕</button>
                        </div>

                        <div v-if="col.key === 'scheduled' && listView" class="min-h-0 flex-1 overflow-auto">
                            <table class="w-full border-collapse text-xs" style="min-width: 380px">
                                <thead class="sticky top-0 bg-purple-100">
                                    <tr>
                                        <th v-for="h in LIST_HEADS" :key="h.field" class="cursor-pointer select-none whitespace-nowrap border border-purple-200 px-2 py-1.5 text-left font-semibold" @click="sortBy(h.field)">
                                            {{ h.label }}<span v-if="listSort.field === h.field">{{ listSort.dir === 'asc' ? '↑' : '↓' }}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white">
                                    <tr v-for="t in listTickets" :key="t.id" :draggable="canManage" class="cursor-pointer hover:bg-purple-50" @dragstart="dragged = t" @dragend="dragged = null; over = null" @click="detailId = t.id">
                                        <td class="border border-purple-100 px-2 py-1 font-mono">{{ t.jobcode || '—' }}</td>
                                        <td class="max-w-[100px] truncate border border-purple-100 px-2 py-1">{{ t.client_name || '—' }}</td>
                                        <td class="max-w-[140px] truncate border border-purple-100 px-2 py-1"><span v-if="t.is_forecast" class="mr-1 rounded bg-amber-200 px-1 text-[10px] font-bold text-amber-900">予定</span>{{ t.title }}</td>
                                        <td class="whitespace-nowrap border border-purple-100 px-2 py-1">{{ t.sales_rep || '—' }}</td>
                                        <td class="whitespace-nowrap border border-purple-100 px-2 py-1">{{ shortDate(t.submission_date) }}</td>
                                        <td class="whitespace-nowrap border border-purple-100 px-2 py-1">{{ shortDate(t.delivery_date) }}</td>
                                    </tr>
                                    <tr v-if="!listTickets.length"><td colspan="6" class="py-6 text-center text-gray-400">件数なし</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-else class="min-h-0 flex-1 overflow-y-auto p-3">
                            <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">
                                <div
                                    v-for="t in columnList(col.key)" :key="t.id"
                                    :draggable="canManage && !picking(col.key)"
                                    class="relative cursor-pointer select-none rounded border border-indigo-400 bg-white shadow-sm hover:shadow-md"
                                    :class="[{ 'opacity-50': dragged?.id === t.id }, { 'ring-2 ring-red-500': picking(col.key) && selected.has(t.id) }]"
                                    @dragstart="dragged = t" @dragend="dragged = null; over = null"
                                    @click="picking(col.key) ? toggleSelect(t.id) : (detailId = t.id)"
                                >
                                    <input v-if="picking(col.key)" type="checkbox" :checked="selected.has(t.id)" class="absolute left-2 top-2 h-5 w-5 rounded border-2 border-red-400 text-red-600" @click.stop="toggleSelect(t.id)" />
                                    <div class="overflow-hidden rounded-t-sm bg-indigo-50" style="aspect-ratio: 210 / 26">
                                        <img v-if="t.image_url" :src="t.image_url" :alt="t.title" class="h-full w-full object-cover" style="object-position: 0% 8%" draggable="false" />
                                        <div v-else class="flex h-full items-center justify-center text-xs text-indigo-300">📄 画像なし</div>
                                    </div>
                                    <div class="rounded-b-sm border-t px-2 py-0.5" :class="[color(t).border, color(t).bg]">
                                        <p class="truncate text-xs leading-tight" :class="color(t).textMain">
                                            <span v-if="t.is_forecast" class="mr-1 rounded bg-amber-200 px-1 text-[10px] font-bold text-amber-900">予定</span><span v-if="t.jobcode" class="font-medium" :class="color(t).textSub">#{{ t.jobcode }}　</span>{{ t.title }}
                                        </p>
                                        <p class="mt-0.5 text-xs leading-tight" :class="color(t).textSub">入稿 {{ shortDate(t.submission_date) }}：納品 {{ shortDate(t.delivery_date) }}</p>
                                    </div>
                                </div>
                            </div>
                            <div v-if="!columnList(col.key).length && dragged" class="flex h-24 items-center justify-center rounded-lg border-2 border-dashed border-gray-300 text-sm text-gray-400">ここにドロップ</div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <TicketDetail
            v-if="detail" :key="detail.id" :ticket="detail" :statuses="statuses" :workers="workers"
            :color-assignments="colorAssignments" :can-manage="canManage"
            @close="detailId = null" @changed="onChanged" @removed="onRemoved"
        />
        <TicketRegister v-if="showRegister" @close="showRegister = false" />
    </AppLayout>
</template>
