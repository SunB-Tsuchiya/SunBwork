<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { yen } from '../format';
import { searchKey } from '../search';

// 年間予定と可変カレンダー。canManage が false の人は見るだけ
const props = defineProps({
    rows: { type: Array, default: () => [] },
    extras: { type: Array, default: () => [] },
    dataUntil: { type: String, default: '' },
    year: { type: Number, required: true },
    years: { type: Array, default: () => [] },
    month: { type: Number, default: 1 },
    canManage: { type: Boolean, default: false },
});

const MONTHS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
const tab = ref('plan');
const month = ref(props.month); // 0 は全部の月
const word = ref('');
const withOnce = ref(false);
const withSkip = ref(false);
const selected = ref(new Set());
const busy = ref(false);

watch(() => props.year, () => {
    month.value = props.month;
    selected.value = new Set();
});
watch(month, () => (selected.value = new Set()));

const monthOf = (date) => Number(date.slice(5, 7));
const day = (date) => (date ? `${monthOf(date)}/${Number(date.slice(8, 10))}` : '');
const hit = (row) => word.value.split(/[\s　]+/).map(searchKey).filter(Boolean)
    .every((w) => searchKey(`${row.client}\u0001${row.title}`).includes(w));

const planRows = computed(() => props.rows.filter((r) =>
    (withOnce.value || r.yearly) && (withSkip.value || r.state !== 'skip') && hit(r)));

// 可変: 受験票でバリアブルの作業があるもの(発送だけのものは出さない)。予測は毎年でなくても全部出し、予測にない実績とボードの伝票も足す
const variableRows = computed(() => [
    ...props.rows.filter((r) => r.variable && r.state !== 'skip').map((r) => ({
        ...r, show: r.on ?? r.date,
        kind: r.yearly ? '毎年' : '去年のみ',
    })),
    ...props.extras.map((e, i) => ({ ...e, key: `extra${i}`, show: e.date, kind: e.kind === 'actual' ? '今年の実績' : 'ボードの伝票', state: e.kind === 'actual' ? 'arrived' : 'board' })),
].filter(hit).sort((a, b) => a.show.localeCompare(b.show)));

const current = computed(() => (tab.value === 'plan' ? planRows.value : variableRows.value));
const dateOf = (r) => (tab.value === 'plan' ? r.date : r.show);
const counts = computed(() => MONTHS.map((m) => current.value.filter((r) => monthOf(dateOf(r)) === m && r.state !== 'skip').length));
const groups = computed(() => MONTHS
    .filter((m) => !month.value || m === month.value)
    .map((m) => {
        const rows = current.value.filter((r) => monthOf(dateOf(r)) === m);
        return { month: m, rows, total: rows.filter((r) => r.state !== 'skip').reduce((sum, r) => sum + (r.base?.amount ?? 0), 0) };
    }));

const STATES = {
    open: { label: '予定', class: 'bg-purple-100 text-purple-800' },
    board: { label: 'ボードにあり', class: 'bg-blue-100 text-blue-800' },
    arrived: { label: '実績あり', class: 'bg-green-100 text-green-800' },
    skip: { label: '今年は来ない', class: 'bg-gray-200 text-gray-600' },
};

const openRows = computed(() => groups.value.flatMap((g) => g.rows).filter((r) => r.state === 'open'));
const allChecked = computed(() => openRows.value.length > 0 && openRows.value.every((r) => selected.value.has(r.key)));
function toggle(key) {
    const next = new Set(selected.value);
    next.has(key) ? next.delete(key) : next.add(key);
    selected.value = next;
}
const toggleAll = () => (selected.value = new Set(allChecked.value ? [] : openRows.value.slice(0, 200).map((r) => r.key)));

const options = { preserveScroll: true, preserveState: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
function register(keys) {
    if (!keys.length || busy.value) return;
    if (keys.length > 1 && !confirm(`${keys.length}件をスケジュールボードの入稿予定に入れますか？`)) return;
    router.post(route('ondemand.yearly.register'), { year: props.year, keys }, { ...options, onSuccess: () => (selected.value = new Set()) });
}
const skip = (row, value) => router.post(route('ondemand.yearly.skip'), { key: row.key, skip: value }, options);
const changeYear = (y) => router.get(route('ondemand.yearly.index'), { year: y }, { preserveState: true });

const tabClass = (on) => ['rounded-md px-4 py-2 text-sm font-semibold', on ? 'bg-cyan-700 text-white' : 'border border-cyan-300 text-cyan-800 hover:bg-cyan-50'];
</script>

<template>
    <AppLayout title="年間予定">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">
                年間予定<span v-if="!canManage" class="ml-2 text-xs font-normal text-gray-500">（閲覧のみ）</span>
            </h2>
        </template>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center gap-2 rounded-lg bg-white p-3 shadow">
                <button type="button" :class="tabClass(tab === 'plan')" @click="tab = 'plan'">年間予定</button>
                <button type="button" :class="tabClass(tab === 'variable')" @click="tab = 'variable'">可変カレンダー（受験票）</button>
                <span class="mx-2 h-6 border-l" />
                <button v-for="y in years" :key="y" type="button" :class="tabClass(y === year)" @click="changeYear(y)">{{ y }}年</button>
                <input v-model="word" type="search" placeholder="得意先・品名で絞込" class="ml-auto w-56 rounded border-gray-300 py-1.5 text-sm" />
            </div>

            <div class="rounded-lg bg-white p-3 shadow">
                <div class="flex flex-wrap gap-1">
                    <button type="button" :class="tabClass(!month)" @click="month = 0">全部</button>
                    <button v-for="m in MONTHS" :key="m" type="button" :class="tabClass(month === m)" @click="month = m">
                        {{ m }}月<span class="ml-1 text-xs font-normal">{{ counts[m - 1] }}</span>
                    </button>
                </div>
                <div v-if="tab === 'plan'" class="mt-2 flex flex-wrap items-center gap-4 text-sm text-gray-700">
                    <label class="flex items-center gap-1"><input v-model="withOnce" type="checkbox" class="rounded text-cyan-700" />去年だけの案件も出す</label>
                    <label class="flex items-center gap-1"><input v-model="withSkip" type="checkbox" class="rounded text-cyan-700" />「今年は来ない」にした案件も出す</label>
                    <button
                        v-if="canManage" type="button" :disabled="!selected.size || busy"
                        class="ml-auto rounded-lg bg-cyan-700 px-4 py-2 font-semibold text-white hover:bg-cyan-800 disabled:opacity-40"
                        @click="register([...selected])"
                    >選んだ{{ selected.size }}件をボードに入れる</button>
                </div>
                <p class="mt-2 text-xs text-gray-500">
                    日付は、過去の SB下版日をずらした予測の納品予定日です。
                    <span v-if="tab === 'variable'">宛名などの可変作業は、この日より前に始まります。</span>
                    <span v-if="dataUntil">実績は {{ dataUntil.replaceAll('-', '/') }} まで。それより後の時期は、一昨年の実績から予測しています。</span>
                </p>
            </div>

            <section v-for="g in groups" :key="g.month" class="rounded-lg bg-white shadow">
                <div class="flex items-center gap-3 border-b px-4 py-2">
                    <h3 class="font-semibold text-gray-800">{{ year }}年{{ g.month }}月</h3>
                    <span class="text-sm text-gray-500">{{ g.rows.length }}件</span>
                    <span v-if="tab === 'plan' && canManage && g.total" class="text-sm text-gray-500">前回の金額の合計 {{ yen(g.total) }}</span>
                </div>
                <div v-if="g.rows.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs text-gray-500">
                            <tr>
                                <th v-if="canManage && tab === 'plan'" class="w-10 px-3 py-2"><input type="checkbox" :checked="allChecked" class="rounded text-cyan-700" aria-label="全部選ぶ" @change="toggleAll" /></th>
                                <th class="whitespace-nowrap px-3 py-2">納品予定日</th>
                                <th class="px-3 py-2">得意先</th>
                                <th class="px-3 py-2">品名</th>
                                <th class="whitespace-nowrap px-3 py-2">{{ tab === 'plan' ? '前回' : '区分' }}</th>
                                <th class="px-3 py-2">状態</th>
                                <th v-if="canManage && tab === 'plan'" class="px-3 py-2" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="r in g.rows" :key="r.key" :class="{ 'opacity-50': r.state === 'skip' }">
                                <td v-if="canManage && tab === 'plan'" class="px-3 py-2">
                                    <input v-if="r.state === 'open'" type="checkbox" :checked="selected.has(r.key)" class="rounded text-cyan-700" :aria-label="`${r.title} を選ぶ`" @change="toggle(r.key)" />
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 font-semibold">{{ day(dateOf(r)) }}</td>
                                <td class="px-3 py-2">{{ r.client }}</td>
                                <td class="px-3 py-2">
                                    {{ r.title }}
                                    <span v-if="tab === 'plan' && !r.yearly" class="ml-1 rounded bg-amber-100 px-1.5 text-xs text-amber-800">去年のみ</span>
                                    <span v-if="tab === 'plan' && r.variable" class="ml-1 rounded bg-pink-100 px-1.5 text-xs text-pink-800">可変</span>
                                    <p v-if="tab === 'plan' && r.memo" class="mt-0.5 whitespace-pre-wrap text-xs text-amber-700">引き継ぎ: {{ r.memo }}</p>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">
                                    <template v-if="tab === 'plan'">
                                        {{ r.base.date.replaceAll('-', '/') }}<span v-if="canManage" class="ml-2">{{ yen(r.base.amount) }}</span>
                                    </template>
                                    <template v-else>{{ r.kind }}</template>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2">
                                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATES[r.state].class">{{ STATES[r.state].label }}</span>
                                    <span v-if="tab === 'plan' && r.on" class="ml-1 text-xs text-gray-500">{{ day(r.on) }}</span>
                                </td>
                                <td v-if="canManage && tab === 'plan'" class="whitespace-nowrap px-3 py-2 text-right">
                                    <a :href="route('ondemand.sheet', { past: r.base.ref })" target="_blank" rel="noopener" class="mr-2 text-xs text-cyan-700 underline">前回の内容で見積</a>
                                    <template v-if="r.state === 'open'">
                                        <button type="button" :disabled="busy" class="rounded bg-cyan-700 px-3 py-1 text-xs font-semibold text-white hover:bg-cyan-800" @click="register([r.key])">ボードに入れる</button>
                                        <button type="button" :disabled="busy" class="ml-1 rounded border border-gray-300 px-2 py-1 text-xs text-gray-600" @click="skip(r, true)">今年は来ない</button>
                                    </template>
                                    <button v-else-if="r.state === 'skip'" type="button" :disabled="busy" class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-600" @click="skip(r, false)">戻す</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="px-4 py-3 text-sm text-gray-400">ありません</p>
            </section>
        </div>
    </AppLayout>
</template>
