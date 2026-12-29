<script setup>
import { computed } from 'vue';
import { channelColors, useSalesChart } from '@/Composables/useSalesChart';

// 年次・期別分析で「合計」を見ているときに出す、経由と独自の割合と、それぞれの金額の多い案件（SBDIRECT_PLAN1.md §12）。
const props = defineProps({ summary: { type: Object, required: true } });
defineEmits(['select-client']);

const { yen } = useSalesChart();

const channels = computed(() => {
    const { standard_amount: standard, direct_amount: direct } = props.summary.kpi;
    const total = standard + direct;
    // どちらかがマイナスだと割合に意味がないので出さない
    const share = (v) => (total > 0 && standard >= 0 && direct >= 0 ? (v / total) * 100 : null);
    return [
        { key: 'standard', label: 'サンエー印刷経由', amount: standard, share: share(standard), text: 'text-blue-700' },
        { key: 'direct', label: '独自受注', amount: direct, share: share(direct), text: 'text-orange-700' },
    ].map((c) => ({ ...c, color: channelColors[c.key], orders: props.summary.top_orders[c.key] }));
});
const hasShare = computed(() => channels.value[0].share !== null);

// 片方しか登録されていない月があると、割合がかたよる
const partialMonths = computed(() => props.summary.monthly.filter((m) => m.registration === 'partial').map((m) => `${m.month ?? m.calendar_month}月`));
</script>

<template>
    <div class="rounded bg-white p-4 shadow">
        <h3 class="mb-2 text-sm font-semibold text-gray-900">サンエー印刷経由と独自受注の割合</h3>

        <div v-if="hasShare" class="flex h-6 w-full gap-0.5 overflow-hidden rounded" role="img" :aria-label="channels.map((c) => `${c.label} ${c.share.toFixed(1)}%`).join('、')">
            <div v-for="c in channels" :key="c.key" :style="{ width: `${c.share}%`, backgroundColor: c.color }" :title="`${c.label}: ${yen(c.amount)}（${c.share.toFixed(1)}%）`"></div>
        </div>
        <p v-if="partialMonths.length" class="mt-1 text-xs text-purple-700">{{ partialMonths.join('・') }}は、経由と独自の片方だけが登録されています。割合は、その分かたよります。</p>

        <div class="mt-3 grid gap-x-8 gap-y-5 lg:grid-cols-2">
            <section v-for="c in channels" :key="c.key" class="min-w-0">
                <p class="flex flex-wrap items-baseline gap-x-3 text-sm">
                    <span class="font-semibold" :class="c.text">{{ c.label }}</span>
                    <span v-if="c.share !== null" class="text-lg font-bold text-gray-900">{{ c.share.toFixed(1) }}%</span>
                    <span class="text-gray-600">{{ yen(c.amount) }}</span>
                </p>
                <p class="mt-2 text-xs font-semibold text-gray-500">金額の多い案件</p>
                <p v-if="!c.orders.length" class="mt-1 text-xs text-gray-400">登録された案件はありません。</p>
                <table v-else class="mt-1 w-full table-fixed text-xs">
                    <tbody>
                        <tr v-for="(o, i) in c.orders" :key="o.order_number" class="border-t border-gray-100 align-top">
                            <td class="w-6 py-1.5 font-bold text-gray-500">{{ i + 1 }}</td>
                            <td class="py-1.5 pr-3">
                                <p class="break-words text-gray-900">{{ o.product_name ?? '（品名なし）' }}</p>
                                <button v-if="o.client_name" type="button" class="text-left text-indigo-700 hover:underline" @click="$emit('select-client', o.client_name)">{{ o.client_name }}</button>
                                <span v-else class="text-gray-400">（得意先未設定）</span>
                                <span class="ml-2 text-gray-400">{{ o.year }}年{{ o.month }}月・{{ o.order_number }}</span>
                            </td>
                            <td class="w-28 py-1.5 text-right font-semibold tabular-nums text-gray-900">{{ yen(o.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </div>
</template>
