<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { num, yen } from '../format';
import SuggestInput from '../SuggestInput.vue';
import { searchKey } from '../search';
import JobRow from './JobRow.vue';

const props = defineProps({
    clients: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    jobs: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    dataUntil: { type: String, default: '' },
});

// メモは行の中で書き換えるので、手元の写しを持つ
const list = reactive(props.jobs.map((j) => ({ ...j })));
const keys = props.jobs.map((j) => searchKey([props.clients[j.c].name, j.name, ...j.items.map((i) => props.items[i])].join('\u0001')));
const suggestions = computed(() => [...new Set([...props.clients.map((c) => c.name), ...props.items, ...props.jobs.map((j) => j.name)])].filter(Boolean));

const tab = ref('search');
const word = ref('');
const year = ref('');
const month = ref('');
const season = ref('');
const view = ref('job');
const sort = ref('date');
const memoOnly = ref(false);
const limit = ref(50);
const openClient = ref(null);

const years = computed(() => [...new Set(props.jobs.flatMap((j) => j.orders.map((o) => o[1].slice(0, 4))))].filter(Boolean).sort().reverse());
const matchesOrder = (o) =>
    (!year.value || o[1].startsWith(year.value))
    && (!month.value || Number(o[1].slice(5, 7)) === month.value)
    && (!season.value || o[3].includes(season.value));

// 言葉は空白で区切り、全部を含むものを出す
const found = computed(() => {
    const words = word.value.split(/[\s　]+/).map(searchKey).filter(Boolean);
    const out = [];
    list.forEach((job, i) => {
        if (!words.every((w) => keys[i].includes(w)) || (memoOnly.value && !job.memo)) return;
        const last = job.orders.find(matchesOrder);
        if (last) out.push({ job, last });
    });
    const by = {
        date: (a, b) => b.last[1].localeCompare(a.last[1]),
        count: (a, b) => b.job.orders.length - a.job.orders.length || b.last[1].localeCompare(a.last[1]),
        total: (a, b) => b.last[2] - a.last[2],
    }[sort.value];
    return out.sort(by);
});

const byClient = computed(() => {
    const groups = new Map();
    for (const row of found.value) {
        if (!groups.has(row.job.c)) groups.set(row.job.c, []);
        groups.get(row.job.c).push(row);
    }
    return [...groups].map(([c, rows]) => ({ client: props.clients[c], rows }))
        .sort((a, b) => a.client.name.localeCompare(b.client.name, 'ja'));
});

// 年ごと: 案件は、受注のあった年のそれぞれに出る
const byYear = computed(() => years.value
    .filter((y) => !year.value || y === year.value)
    .map((y) => ({
        year: y,
        rows: found.value.map(({ job }) => ({ job, last: job.orders.find((o) => o[1].startsWith(y) && matchesOrder(o)) })).filter((r) => r.last)
            .sort((a, b) => b.last[1].localeCompare(a.last[1])),
    }))
    .filter((g) => g.rows.length));
const openYear = ref(null);

const upcomingRows = computed(() => props.upcoming.map((u) => ({
    job: list[u.job],
    last: list[u.job].orders.find((o) => o[1] === u.last) ?? list[u.job].orders[0],
    note: `${u.expected.slice(5).replace('-', '/')}ごろ（${u.years === 1 ? '去年' : 'おととし'}は ${u.last}）`,
})));

watch([word, year, month, season, view, sort, memoOnly], () => {
    limit.value = 50;
    openClient.value = null;
    openYear.value = null;
});

const clear = () => { word.value = ''; year.value = ''; month.value = ''; season.value = ''; memoOnly.value = false; };
const chip = (active) => ['rounded-full px-3 py-1 text-xs font-medium transition-colors', active ? 'bg-cyan-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'];
const tabClass = (key) => ['border-b-2 px-4 py-2 text-sm font-semibold', tab.value === key ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-gray-500 hover:text-cyan-800'];
</script>

<template>
    <AppLayout title="過去の案件">
        <template #header><h2 class="text-xl font-semibold text-gray-800">過去の案件</h2></template>

        <div class="rounded bg-white p-4 shadow sm:p-6">
            <p v-if="!jobs.length" class="text-gray-600">過去の明細がまだ取り込まれていません。</p>
            <template v-else>
                <div class="mb-4 flex gap-1 border-b">
                    <button type="button" :class="tabClass('search')" @click="tab = 'search'">案件をさがす</button>
                    <button type="button" :class="tabClass('upcoming')" @click="tab = 'upcoming'">そろそろ来る案件（{{ num(upcoming.length) }}）</button>
                </div>

                <template v-if="tab === 'upcoming'">
                    <p class="mb-3 text-sm text-gray-600">
                        去年かおととしの今ごろに受注があり、今回はまだ実績にない案件です（今日の2週間前から2か月先まで）。<br>
                        実績データは <strong>{{ dataUntil }}</strong> までです。それより後の受注は、反映されていません。
                    </p>
                    <p v-if="!upcomingRows.length" class="py-6 text-center text-sm text-gray-400">該当する案件はありません。</p>
                    <JobRow v-for="row in upcomingRows.slice(0, limit)" :key="`u-${row.job.c}-${row.job.id}`" :job="row.job" :client="clients[row.job.c]" :last="row.last" :note="row.note" />
                    <button v-if="upcomingRows.length > limit" type="button" class="mt-4 rounded-md border border-cyan-700 px-4 py-2 text-sm text-cyan-700" @click="limit += 50">さらに表示</button>
                </template>

                <template v-else>
                    <SuggestInput v-model="word" :options="suggestions" placeholder="得意先・品名・項目で検索（空白で区切ると、両方を含むもの）" class="mb-3 w-full max-w-xl" />
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <span class="w-10 text-xs text-gray-500">年</span>
                        <button type="button" :class="chip(!year)" @click="year = ''">すべて</button>
                        <button v-for="y in years" :key="y" type="button" :class="chip(year === y)" @click="year = y">{{ y }}</button>
                    </div>
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <span class="w-10 text-xs text-gray-500">時期</span>
                        <button type="button" :class="chip(!month && !season)" @click="month = ''; season = ''">すべて</button>
                        <button v-for="m in 12" :key="m" type="button" :class="chip(month === m)" @click="month = month === m ? '' : m">{{ m }}月</button>
                        <button v-for="s in ['春', '夏', '秋', '冬']" :key="s" type="button" :class="chip(season === s)" @click="season = season === s ? '' : s">{{ s }}</button>
                    </div>
                    <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
                        <span class="flex gap-2">
                            <button type="button" :class="chip(view === 'job')" @click="view = 'job'">案件ごと</button>
                            <button type="button" :class="chip(view === 'client')" @click="view = 'client'">得意先ごと</button>
                            <button type="button" :class="chip(view === 'year')" @click="view = 'year'">年ごと</button>
                        </span>
                        <select v-if="view !== 'year'" v-model="sort" class="rounded-md border-gray-300 py-1 text-xs">
                            <option value="date">新しい順</option>
                            <option value="count">回数の多い順</option>
                            <option value="total">金額の大きい順</option>
                        </select>
                        <label class="flex items-center gap-1 text-xs text-gray-600"><input v-model="memoOnly" type="checkbox" class="rounded border-gray-300" />メモのある案件だけ</label>
                        <span class="text-xs text-gray-500">{{ num(found.length) }}件（実績は {{ dataUntil }} まで）</span>
                        <button type="button" class="text-xs text-gray-500 underline" @click="clear">条件を消す</button>
                    </div>

                    <p v-if="!found.length" class="py-6 text-center text-sm text-gray-400">該当する案件はありません。言葉を短くするか、条件を消してください。</p>

                    <template v-else-if="view === 'job'">
                        <JobRow v-for="row in found.slice(0, limit)" :key="`${row.job.c}-${row.job.id}`" :job="row.job" :client="clients[row.job.c]" :last="row.last" />
                        <button v-if="found.length > limit" type="button" class="mt-4 rounded-md border border-cyan-700 px-4 py-2 text-sm text-cyan-700" @click="limit += 50">さらに表示</button>
                    </template>

                    <template v-else-if="view === 'client'">
                        <div v-for="g in byClient" :key="g.client.id" class="border-b">
                            <button type="button" class="flex w-full items-center justify-between py-2 text-left hover:bg-cyan-50" @click="openClient = openClient === g.client.id ? null : g.client.id; limit = 50">
                                <span class="font-medium text-gray-900"><span class="mr-1 text-gray-400">{{ openClient === g.client.id ? '▼' : '▶' }}</span>{{ g.client.name || '（名前なし）' }}</span>
                                <span class="text-sm text-gray-500">{{ num(g.rows.length) }}案件</span>
                            </button>
                            <div v-if="openClient === g.client.id" class="pb-2 pl-4">
                                <Link :href="route('ondemand.clients.show', { client: g.client.id })" class="text-xs text-cyan-700 underline">年ごとの金額の表を見る</Link>
                                <JobRow v-for="row in g.rows.slice(0, limit)" :key="`${row.job.c}-${row.job.id}`" :job="row.job" :client="g.client" :last="row.last" />
                                <button v-if="g.rows.length > limit" type="button" class="mt-2 text-sm text-cyan-700 underline" @click="limit += 50">さらに表示</button>
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div v-for="g in byYear" :key="g.year" class="border-b">
                            <button type="button" class="flex w-full items-center justify-between py-2 text-left hover:bg-cyan-50" @click="openYear = openYear === g.year ? null : g.year; limit = 50">
                                <span class="font-medium text-gray-900"><span class="mr-1 text-gray-400">{{ openYear === g.year ? '▼' : '▶' }}</span>{{ g.year }}年</span>
                                <span class="text-sm text-gray-500">{{ num(g.rows.length) }}案件 ／ {{ yen(g.rows.reduce((sum, r) => sum + r.job.orders.filter((o) => o[1].startsWith(g.year) && matchesOrder(o)).reduce((s, o) => s + o[2], 0), 0)) }}</span>
                            </button>
                            <div v-if="openYear === g.year" class="pb-2 pl-4">
                                <JobRow v-for="row in g.rows.slice(0, limit)" :key="`${g.year}-${row.job.c}-${row.job.id}`" :job="row.job" :client="clients[row.job.c]" :last="row.last" />
                                <button v-if="g.rows.length > limit" type="button" class="mt-2 text-sm text-cyan-700 underline" @click="limit += 50">さらに表示</button>
                            </div>
                        </div>
                    </template>
                </template>
            </template>
        </div>
    </AppLayout>
</template>
