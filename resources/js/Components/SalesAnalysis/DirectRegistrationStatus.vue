<script setup>
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { useSalesChart } from '@/Composables/useSalesChart';

// データ登録状況の「独自受注」タブ（SBDIRECT_PLAN1.md §11）。
// B（受注の一覧）は出荷日があるので月別、A（作業明細）は日付がないので部署別に、登録の有無を示す。
const props = defineProps({ routePrefix: { type: String, required: true } });
const rn = (name) => `${props.routePrefix}.sales_analysis.${name}`;
const { yen } = useSalesChart();

const loading = ref(true);
const errorMessage = ref('');
const years = ref([]);
const expanded = ref({});

onMounted(async () => {
    try {
        years.value = (await axios.get(route(rn('api.registration_status.direct')))).data.years;
    } catch {
        errorMessage.value = 'データの取得に失敗しました。';
    } finally {
        loading.value = false;
    }
});

const CELL = {
    has_sales: 'bg-green-100 text-green-800',
    zero: 'bg-sky-100 text-sky-700',
    no_data: 'bg-gray-200 text-gray-500',
    future: 'bg-gray-50 text-gray-300',
};
const cellTitle = (m) => {
    if (m.state === 'future') return 'まだ来ていない月';
    if (m.state === 'no_data') return '未登録';
    return `受注 ${m.order_count}件 / ${yen(m.amount)}`;
};

// 足りないファイル（なければ空）
const missing = (y) => [...(y.ledger ? [] : ['B']), ...y.lines.filter((l) => !l.file).map((l) => `A ${l.label}`)];
const dateOf = (iso) => (iso ? new Date(iso).toLocaleDateString('sv-SE') : '');
const dateTimeOf = (iso) => (iso ? new Date(iso).toLocaleString('sv-SE').slice(0, 16) : '');
</script>

<template>
    <p v-if="errorMessage" class="rounded bg-red-50 p-3 text-sm text-red-700">{{ errorMessage }}</p>
    <p v-else-if="loading" class="text-sm text-gray-500">読み込み中...</p>

    <div v-else-if="!years.length" class="rounded bg-white p-6 shadow">
        <p class="text-sm text-gray-500">独自受注の取込データはまだありません。</p>
        <Link :href="route(rn('direct_import.create'))" class="mt-4 inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">独自受注の読み込みへ</Link>
    </div>

    <div v-else class="rounded bg-white shadow">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-gray-100 px-4 py-2 text-xs text-gray-500">
            <span><b class="text-gray-700">A</b> 作業明細（部署ごと・年単位）</span>
            <span><b class="text-gray-700">B</b> 受注の一覧（金額と出荷日）</span>
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-green-100"></span>登録済み</span>
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-sky-100"></span>登録済み・受注なし</span>
            <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-gray-200"></span>未登録</span>
            <Link :href="route(rn('direct_import.create'))" class="ml-auto rounded-md border border-indigo-300 px-3 py-1 font-semibold text-indigo-700 hover:bg-indigo-50">独自受注の読み込みへ</Link>
        </div>

        <div class="divide-y divide-gray-100">
            <div v-for="y in years" :key="y.year">
                <div class="flex flex-col gap-3 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                        <button type="button" class="w-40 shrink-0 text-left" :aria-expanded="!!expanded[y.year]" @click="expanded[y.year] = !expanded[y.year]">
                            <span class="text-sm font-bold text-gray-900">{{ expanded[y.year] ? '▼' : '▶' }} {{ y.year }}年</span>
                            <span v-if="!missing(y).length" class="mt-0.5 block text-xs text-gray-500">A・Bとも登録済み</span>
                            <span v-else class="mt-0.5 block text-xs font-semibold text-amber-700">未登録: {{ missing(y).join('・') }}</span>
                        </button>

                        <div class="space-y-1.5">
                            <div class="flex items-center gap-2">
                                <span class="w-4 text-xs font-bold text-gray-700">B</span>
                                <div class="grid grid-cols-12 gap-1">
                                    <span v-for="m in y.months" :key="m.month" class="flex h-7 w-7 items-center justify-center rounded text-[10px] font-semibold sm:w-8" :class="CELL[m.state]" :title="`${m.month}月: ${cellTitle(m)}`">{{ m.month }}</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="w-4 text-xs font-bold text-gray-700">A</span>
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="l in y.lines"
                                        :key="l.key"
                                        class="rounded px-2 py-1 text-[11px] font-semibold"
                                        :class="l.file ? CELL.has_sales : CELL.no_data"
                                        :title="l.file ? `${l.file.original_filename}（${dateOf(l.file.imported_at)} 登録）` : '未登録'"
                                    >{{ l.label }} {{ l.file ? `${l.file.order_count.toLocaleString()}件` : '未登録' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-xs text-gray-600 lg:text-right">
                        <p><span class="text-sm font-semibold text-gray-900">{{ yen(y.total_amount) }}</span><span class="ml-3">受注 {{ y.order_count.toLocaleString() }}件</span></p>
                        <p v-if="y.without_ledger_count" class="mt-0.5 text-amber-700">Bにない受注 {{ y.without_ledger_count }}件（売上に入っていません）</p>
                        <p v-if="y.without_lines_count" class="mt-0.5 text-gray-500">Aにない受注 {{ y.without_lines_count }}件</p>
                        <p v-if="y.unassigned_count" class="mt-0.5 text-gray-500">部署未定 {{ y.unassigned_count }}件（{{ yen(y.unassigned_amount) }}）</p>
                    </div>
                </div>

                <div v-if="expanded[y.year]" class="overflow-x-auto bg-gray-50 px-4 py-3">
                    <table v-if="y.files.length" class="min-w-full text-xs">
                        <thead>
                            <tr class="text-left text-gray-500"><th class="py-1 pr-4">種類</th><th class="py-1 pr-4">ファイル名</th><th class="py-1 pr-4 text-right">受注</th><th class="py-1 pr-4">版</th><th class="py-1 pr-4">状態</th><th class="py-1 pr-4">登録日時</th><th class="py-1">担当</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="(f, i) in y.files" :key="i" class="border-t border-gray-200" :class="f.is_current ? '' : 'text-gray-400'">
                                <td class="py-1 pr-4">{{ f.kind === 'ledger' ? 'B 受注の一覧' : `A 作業明細（${f.department_label}）` }}</td>
                                <td class="py-1 pr-4">{{ f.original_filename }}</td>
                                <td class="py-1 pr-4 text-right tabular-nums">{{ f.order_count.toLocaleString() }}件</td>
                                <td class="py-1 pr-4">v{{ f.version }}</td>
                                <td class="py-1 pr-4">{{ f.is_current ? '有効' : '差し替え済み' }}</td>
                                <td class="py-1 pr-4">{{ dateTimeOf(f.imported_at) }}</td>
                                <td class="py-1">{{ f.imported_by }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-xs text-gray-500">ファイルがありません。</p>
                </div>
            </div>
        </div>
    </div>
</template>
