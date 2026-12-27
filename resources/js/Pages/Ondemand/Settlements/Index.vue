<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import SuggestInput from '../SuggestInput.vue';
import { searchKey } from '../search';

const props = defineProps({ rows: { type: Array, default: () => [] } });

const STATUSES = [
    { key: 'open', label: '未精算', match: (r) => r.status !== '確定' },
    { key: 'done', label: '確定済み', match: (r) => r.status === '確定' },
    { key: 'all', label: 'すべて', match: () => true },
];
const COLUMNS = [
    { key: 'estimate_date', label: '見積日' },
    { key: 'saved_at', label: '保存日時' },
    { key: 'client', label: '得意先' },
    { key: 'title', label: '案件（品名）' },
    { key: 'total', label: '見積の合計(税抜)', right: true },
    { key: 'status', label: '精算' },
];

const canManage = computed(() => usePage().props.auth?.user?.ondemandAccess === 'manage');
const status = ref('open');
const word = ref('');
const sort = ref({ key: 'estimate_date', asc: false });

const options = computed(() => [...new Set(props.rows.flatMap((r) => [r.client, r.title]).filter(Boolean))]);
const shown = computed(() => {
    const filter = STATUSES.find((s) => s.key === status.value).match;
    const text = searchKey(word.value);
    const { key, asc } = sort.value;
    const compare = (a, b) => (key === 'total' ? a.total - b.total : String(a[key]).localeCompare(String(b[key]), 'ja'));

    return props.rows
        .filter((r) => filter(r) && (!text || searchKey(`${r.client} ${r.title} ${r.order_number}`).includes(text)))
        .sort((a, b) => (asc ? 1 : -1) * compare(a, b));
});
const count = (s) => props.rows.filter(s.match).length;

function sortBy(key) {
    sort.value = { key, asc: sort.value.key === key ? !sort.value.asc : ['client', 'title'].includes(key) };
}
</script>

<template>
    <AppLayout title="Ondemand 精算">
        <template #header><h2 class="text-xl font-semibold text-gray-800">精算</h2></template>

        <div class="rounded bg-white p-6 shadow">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <div class="flex gap-1">
                    <button
                        v-for="s in STATUSES" :key="s.key" type="button" class="rounded-md border px-3 py-1.5 text-sm"
                        :class="status === s.key ? 'border-cyan-700 bg-cyan-700 text-white' : 'border-gray-300 text-gray-700 hover:bg-cyan-50'"
                        @click="status = s.key"
                    >{{ s.label }}（{{ count(s) }}）</button>
                </div>
                <SuggestInput v-model="word" :options="options" placeholder="得意先・案件・受注No で検索" class="w-full max-w-md" />
            </div>

            <p v-if="!rows.length" class="text-gray-600">保存した見積がまだありません。「見積もり」で作って「保存」を押すと、ここに出ます。</p>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left text-gray-600">
                            <th v-for="c in COLUMNS" :key="c.key" class="py-2 pr-4" :class="{ 'text-right': c.right }">
                                <button type="button" class="font-semibold hover:text-cyan-700" @click="sortBy(c.key)">
                                    {{ c.label }} {{ sort.key === c.key ? (sort.asc ? '▲' : '▼') : '' }}
                                </button>
                            </th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.id" class="border-b hover:bg-cyan-50">
                            <td class="py-2 pr-4 whitespace-nowrap">{{ r.estimate_date }}</td>
                            <td class="py-2 pr-4 whitespace-nowrap">{{ r.saved_at }}</td>
                            <td class="py-2 pr-4">{{ r.client || '（得意先なし）' }}</td>
                            <td class="py-2 pr-4">{{ r.title || '（品名なし）' }}</td>
                            <td class="py-2 pr-4 text-right">{{ r.total_label }}</td>
                            <td class="py-2 pr-4 whitespace-nowrap">{{ r.status || '未着手' }}</td>
                            <td class="py-2 whitespace-nowrap">
                                <Link :href="route('ondemand.settlements.show', r.id)" class="mr-3 rounded-md bg-cyan-700 px-3 py-1.5 text-white hover:bg-cyan-800">
                                    {{ r.status === '確定' || !canManage ? '内容を見る' : '精算する' }}
                                </Link>
                                <a :href="route('ondemand.sheet', { open: r.id })" target="_blank" rel="noopener" class="text-cyan-700 underline">見積を開く</a>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!shown.length" class="py-4 text-gray-600">該当するものがありません。</p>
            </div>
        </div>
    </AppLayout>
</template>
