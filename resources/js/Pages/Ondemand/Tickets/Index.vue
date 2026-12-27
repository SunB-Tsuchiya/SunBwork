<script setup>
import TicketDetail from '@/Components/Ondemand/TicketDetail.vue';
import TicketRegister from '@/Components/Ondemand/TicketRegister.vue';
import { parseToYMD, statusBadge, ymd } from '@/Components/Ondemand/schedule';
import AppLayout from '@/layouts/AppLayout.vue';
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps({
    tickets: { type: Array, default: () => [] },
    statuses: { type: Object, default: () => ({}) },
    workers: { type: Array, default: () => [] },
    monthOptions: { type: Array, default: () => [] },
    q: { type: String, default: '' },
    period: { type: String, default: '' },
    hide_completed: { type: Boolean, default: true },
});

const q = ref(props.q);
const period = ref(props.period || 'all');
const hide = ref(props.hide_completed);
function apply() {
    router.get(route('ondemand.tickets.index'), {
        q: q.value, period: period.value === 'all' ? '' : period.value, hide_completed: hide.value ? 1 : 0,
    }, { preserveState: true, replace: true });
}
watch([period, hide], apply);

const viewMode = ref('submission');
const viewModes = [{ key: 'submission', label: '入稿日ごと' }, { key: 'delivery', label: '納品日ごと' }, { key: 'client', label: 'クライアントごと' }];
const sortDir = ref('asc');
const dateRaw = ref('');
const dateFilter = ref('');
const onCalendar = (value) => {
    if (!value) return;
    const [, m, d] = value.split('-');
    dateFilter.value = value;
    dateRaw.value = `${Number(m)}/${Number(d)}`;
};
const dateLabel = (value) => {
    const d = new Date(`${ymd(value)}T00:00:00`);
    return `${d.getFullYear()}年${d.getMonth() + 1}月${d.getDate()}日（${'日月火水木金土'[d.getDay()]}）`;
};

const groups = computed(() => {
    const byClient = viewMode.value === 'client';
    const field = viewMode.value === 'delivery' ? 'delivery_date' : 'submission_date';
    const map = new Map();
    for (const t of props.tickets) {
        const key = (byClient ? t.client_name : ymd(t[field])) || '';
        if (!map.has(key)) {
            const empty = byClient ? '（クライアント未設定）' : `${field === 'delivery_date' ? '納品日' : '入稿日'}未設定`;
            map.set(key, { key, label: key ? (byClient ? key : dateLabel(key)) : empty, items: [] });
        }
        map.get(key).items.push(t);
    }
    let list = [...map.values()];
    if (byClient) return list;
    if (dateFilter.value) list = list.filter((g) => g.key === dateFilter.value);
    // 日付のないものは常に末尾
    return list.sort((a, b) => (!a.key ? 1 : !b.key ? -1 : a.key.localeCompare(b.key) * (sortDir.value === 'asc' ? 1 : -1)));
});

// 詳細を開いたまま内容を変えられるように、選んだ番号だけを持つ
const detailId = ref(null);
const detail = computed(() => props.tickets.find((t) => t.id === detailId.value) ?? null);
const refresh = () => router.reload({ only: ['tickets'] });
const onChanged = (fields) => {
    Object.assign(props.tickets.find((t) => t.id === fields.id) ?? {}, fields);
    refresh();
};
const onRemoved = () => {
    detailId.value = null;
    refresh();
};
const showRegister = ref(false);
</script>

<template>
    <AppLayout title="伝票一覧">
        <template #header>
            <h2 class="text-xl font-semibold text-gray-800">伝票一覧</h2>
        </template>
        <template #headerExtras>
            <button type="button" class="rounded bg-cyan-700 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-800" @click="showRegister = true">＋ 伝票登録</button>
        </template>

        <div class="rounded bg-white px-4 py-6 shadow sm:p-6">
            <form class="flex items-center gap-2" @submit.prevent="apply">
                <input v-model="q" placeholder="案件名・クライアント・番号・担当で検索" class="w-full rounded border-gray-300 text-sm sm:w-80" />
                <button class="rounded bg-blue-600 px-3 py-2 text-sm text-white">検索</button>
                <button type="button" class="rounded border px-3 py-2 text-sm" @click="q = ''; apply()">クリア</button>
            </form>
            <div class="mt-3 flex flex-wrap items-center gap-4 text-sm text-gray-700">
                <label class="flex items-center gap-2">年月:
                    <select v-model="period" class="rounded border-gray-300 text-sm">
                        <option value="all">全期間</option>
                        <option v-for="m in monthOptions" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </select>
                </label>
                <label class="flex cursor-pointer items-center gap-2"><input v-model="hide" type="checkbox" class="rounded border-gray-300" />納品済み・削除を表示しない</label>
            </div>
            <div class="mt-4 flex w-fit gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1">
                <button v-for="mode in viewModes" :key="mode.key" type="button" class="rounded px-4 py-1.5 text-sm" :class="viewMode === mode.key ? 'bg-white font-semibold text-cyan-700 shadow-sm' : 'text-gray-600'" @click="viewMode = mode.key">{{ mode.label }}</button>
            </div>
            <div v-if="viewMode !== 'client'" class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                <button v-for="o in [['asc', '↑ 昇順'], ['desc', '↓ 降順']]" :key="o[0]" type="button" class="rounded px-3 py-1" :class="sortDir === o[0] ? 'bg-cyan-600 text-white' : 'border border-gray-300 text-gray-600'" @click="sortDir = o[0]">{{ o[1] }}</button>
                <span class="text-gray-600">日付で絞込:</span>
                <input v-model="dateRaw" placeholder="MM/DD" maxlength="5" class="w-20 rounded border-gray-300 px-1.5 py-1 text-xs" @change="dateFilter = parseToYMD(dateRaw)" />
                <div class="relative">
                    <button type="button" class="rounded border border-gray-300 px-1.5 py-1 text-sm" title="カレンダーから選択">🗓</button>
                    <input type="date" :value="dateFilter" class="absolute inset-0 w-full cursor-pointer opacity-0" tabindex="-1" @change="onCalendar($event.target.value)" />
                </div>
                <button v-if="dateRaw" type="button" class="rounded bg-gray-200 px-1.5 py-0.5" @click="dateRaw = ''; dateFilter = ''">✕</button>
            </div>

            <div class="mt-4 overflow-x-auto">
                <div v-if="!groups.length" class="py-8 text-center text-sm text-gray-400">表示するデータがありません。</div>
                <template v-for="group in groups" :key="group.key">
                    <div class="mt-4 rounded bg-gray-100 px-4 py-1.5 text-sm font-semibold text-gray-700">{{ group.label }}<span class="ml-2 text-xs font-normal text-gray-500">{{ group.items.length }} 件</span></div>
                    <table class="w-full table-fixed border" style="min-width: 640px">
                        <colgroup><col style="width: 100px"><col style="width: 100px"><col style="width: 110px"><col><col style="width: 160px"><col style="width: 100px"><col style="width: 90px"></colgroup>
                        <thead>
                            <tr class="bg-gray-50">
                                <th v-for="h in ['入稿日', '納品日', '伝票番号', '案件名', 'クライアント', '担当営業', '状態']" :key="h" class="border px-3 py-1.5 text-left text-xs font-medium text-gray-500">{{ h }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in group.items" :key="t.id" class="cursor-pointer text-sm text-gray-600 hover:bg-gray-100" role="button" @click="detailId = t.id">
                                <td class="border px-3 py-2">{{ t.submission_date || '—' }}</td>
                                <td class="border px-3 py-2">{{ t.delivery_date || '—' }}</td>
                                <td class="break-words border px-3 py-2">{{ t.jobcode || '—' }}</td>
                                <td class="break-words border px-3 py-2 font-medium text-gray-800"><span v-if="t.is_forecast" class="mr-1 rounded bg-amber-200 px-1 text-[10px] font-bold text-amber-900">予定</span>{{ t.title }}</td>
                                <td class="break-words border px-3 py-2">{{ t.client_name || '—' }}</td>
                                <td class="break-words border px-3 py-2">{{ t.sales_rep || '—' }}</td>
                                <td class="border px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="statusBadge(t.status)">{{ statuses[t.status] ?? t.status }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </div>
        </div>

        <TicketDetail v-if="detail" :key="detail.id" :ticket="detail" :statuses="statuses" :workers="workers" can-manage @close="detailId = null" @changed="onChanged" @removed="onRemoved" />
        <TicketRegister v-if="showRegister" @close="showRegister = false" />
    </AppLayout>
</template>
