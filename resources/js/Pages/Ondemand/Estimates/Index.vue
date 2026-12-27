<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import SuggestInput from '../SuggestInput.vue';
import { searchKey } from '../search';

// 見積もり一覧。精算が確定したものは出さない(精算一覧で見る)
const props = defineProps({ rows: { type: Array, default: () => [] } });

const COLUMNS = [
    { key: 'estimate_date', label: '見積日' },
    { key: 'saved_at', label: '保存日時' },
    { key: 'client', label: '得意先' },
    { key: 'title', label: '案件（品名）' },
    { key: 'total', label: '見積の合計(税抜)', right: true },
];

const canManage = computed(() => usePage().props.auth?.user?.ondemandAccess === 'manage');
const word = ref('');
const sort = ref({ key: 'saved_at', asc: false });

const options = computed(() => [...new Set(props.rows.flatMap((r) => [r.client, r.title]).filter(Boolean))]);
const shown = computed(() => {
    const text = searchKey(word.value);
    const { key, asc } = sort.value;
    const compare = (a, b) => (key === 'total' ? a.total - b.total : String(a[key]).localeCompare(String(b[key]), 'ja'));

    return props.rows
        .filter((r) => !text || searchKey(`${r.client} ${r.title}`).includes(text))
        .sort((a, b) => (asc ? 1 : -1) * compare(a, b));
});

function sortBy(key) {
    sort.value = { key, asc: sort.value.key === key ? !sort.value.asc : ['client', 'title'].includes(key) };
}

// 見積は別のタブで作るので、この画面に戻ったら読み直す
const reload = () => router.reload({ only: ['rows'] });
onMounted(() => window.addEventListener('focus', reload));
onBeforeUnmount(() => window.removeEventListener('focus', reload));
</script>

<template>
    <AppLayout title="Ondemand 見積もり一覧">
        <template #header><h2 class="text-xl font-semibold text-gray-800">見積もり一覧</h2></template>

        <div class="rounded bg-white p-6 shadow">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <a v-if="canManage" :href="route('ondemand.sheet')" target="_blank" rel="noopener" class="rounded-md bg-cyan-700 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-800">＋ 見積もり作成</a>
                <SuggestInput v-model="word" :options="options" placeholder="得意先・案件で検索" class="w-full max-w-md" />
                <span class="text-sm text-gray-600">{{ shown.length }} 件</span>
            </div>

            <p v-if="!rows.length" class="text-gray-600">表示する見積がありません。「見積もり作成」で作って「保存」を押すと、ここに出ます。</p>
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
                            <td class="whitespace-nowrap py-2 pr-4">{{ r.estimate_date }}</td>
                            <td class="whitespace-nowrap py-2 pr-4">{{ r.saved_at }}</td>
                            <td class="py-2 pr-4">{{ r.client || '（得意先なし）' }}</td>
                            <td class="py-2 pr-4">
                                {{ r.title || '（品名なし）' }}
                                <span v-if="r.status === '下書き'" class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800">精算中</span>
                            </td>
                            <td class="py-2 pr-4 text-right">{{ r.total_label }}</td>
                            <td class="whitespace-nowrap py-2">
                                <a :href="route('ondemand.sheet', { open: r.id })" target="_blank" rel="noopener" class="mr-3 rounded-md bg-cyan-700 px-3 py-1.5 text-white hover:bg-cyan-800">見積を開く</a>
                                <Link :href="route('ondemand.settlements.show', r.id)" class="text-cyan-700 underline">{{ canManage ? '精算する' : '精算を見る' }}</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!shown.length" class="py-4 text-gray-600">該当するものがありません。</p>
            </div>
        </div>
    </AppLayout>
</template>
