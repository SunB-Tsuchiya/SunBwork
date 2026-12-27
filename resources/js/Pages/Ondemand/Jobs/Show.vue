<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { num, yen } from '../format';

const props = defineProps({
    client: { type: Object, required: true },
    job: { type: Object, required: true },
    orders: { type: Array, default: () => [] },
    base: { type: Object, required: true },
    lines: { type: Array, default: () => [] },
    otherJobs: { type: Array, default: () => [] },
    memo: { type: Object, default: null },
});

const SOURCE = { job: '同じ案件', client: '同じ得意先', all: '全体' };

// 0円の行は、入力の誤りのことがあるので、最初は合計に入れない
const rows = ref([]);
watch(
    () => props.lines,
    (lines) => (rows.value = lines.map((l) => ({ ...l, use: l.base_amount > 0, qty: l.quantity, price: l.unit_price }))),
    { immediate: true },
);

const amount = (row) => Math.round((Number(row.qty) || 0) * (Number(row.price) || 0));
const total = computed(() => rows.value.filter((r) => r.use).reduce((sum, r) => sum + amount(r), 0));

const years = computed(() => Object.entries(props.job.years).sort(([a], [b]) => a - b));

const chooseBase = (ref_) =>
    router.get(
        route('ondemand.jobs.show', { client: props.client.id, job: props.job.id }),
        { base: ref_ },
        { preserveScroll: true },
    );

const params = () => ({ client: props.client.id, job: props.job.id });
const mergeSource = ref('');
const merge = () => {
    if (mergeSource.value && confirm('選んだ案件を、この案件にまとめます。よいですか？')) {
        router.post(route('ondemand.jobs.merge', params()), { source: mergeSource.value });
    }
};
const products = computed(() => [...new Map(props.orders.map((o) => [o.product_hash, o.product])).entries()]);
const splitProducts = ref([]);
const split = () => {
    if (splitProducts.value.length && confirm('選んだ品名を、別の案件に分けます。よいですか？')) {
        router.post(route('ondemand.jobs.split', params()), { products: splitProducts.value }, { onSuccess: () => (splitProducts.value = []) });
    }
};
const reset = () => {
    if (confirm('この案件の手作業のまとめ方を取り消して、自動のまとめ方に戻します。よいですか？')) {
        router.post(route('ondemand.jobs.reset', params()));
    }
};
</script>

<template>
    <AppLayout title="Ondemand 案件の詳細">
        <template #header><h2 class="text-xl font-semibold text-gray-800">{{ job.name }}</h2></template>

        <div class="space-y-6">
            <div v-if="memo" class="rounded border-l-4 border-amber-400 bg-amber-50 p-4">
                <div class="text-xs font-semibold text-amber-800">引き継ぎメモ（{{ memo.at }} {{ memo.by }}）</div>
                <p class="mt-1 whitespace-pre-wrap text-sm text-gray-800">{{ memo.note }}</p>
            </div>
            <div class="rounded bg-white p-6 shadow">
                <Link :href="route('ondemand.clients.show', { client: client.id })" class="text-sm text-cyan-700 underline">← {{ client.name }} の案件</Link>
                <div class="mt-4 flex flex-wrap gap-3">
                    <div v-for="[year, v] in years" :key="year" class="rounded border border-gray-200 px-4 py-2 text-right">
                        <div class="text-xs text-gray-500">{{ year }}年（{{ v.count }}回）</div>
                        <div class="font-semibold">{{ yen(v.total) }}</div>
                    </div>
                </div>

                <h3 class="mb-2 mt-6 font-semibold text-gray-800">各回</h3>
                <div class="max-h-80 overflow-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-gray-600">
                                <th class="py-1 pr-4">下版日</th>
                                <th class="py-1 pr-4">時期</th>
                                <th class="py-1 pr-4">品名</th>
                                <th class="py-1 pr-4 text-right">明細</th>
                                <th class="py-1 pr-4 text-right">金額</th>
                                <th class="py-1"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="o in orders" :key="o.ref" class="border-b" :class="o.ref === base.ref ? 'bg-cyan-50' : ''">
                                <td class="whitespace-nowrap py-1 pr-4">{{ o.date }}</td>
                                <td class="whitespace-nowrap py-1 pr-4">{{ o.slot }}</td>
                                <td class="py-1 pr-4">{{ o.product }}</td>
                                <td class="py-1 pr-4 text-right">{{ o.line_count }}行</td>
                                <td class="whitespace-nowrap py-1 pr-4 text-right">{{ yen(o.total) }}</td>
                                <td class="whitespace-nowrap py-1 text-right">
                                    <span v-if="o.ref === base.ref" class="text-xs font-semibold text-cyan-700">試算の元</span>
                                    <button v-else type="button" class="rounded border border-cyan-700 px-2 py-0.5 text-xs text-cyan-700" @click="chooseBase(o.ref)">この回で試算</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded bg-white p-6 shadow">
                <h3 class="font-semibold text-gray-800">次の金額の試算</h3>
                <p class="mb-3 text-sm text-gray-600">
                    {{ base.date }} {{ base.slot }} の明細が元です。台数と単価は直せます。過去の実績からの参考値で、保存はされません。
                </p>
                <a :href="route('ondemand.sheet', { past: base.ref })" class="mb-3 inline-block rounded-md bg-cyan-700 px-4 py-2 text-sm font-semibold text-white">
                    この回で見積書を作る
                </a>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-gray-600">
                                <th class="py-1 pr-2">含める</th>
                                <th class="py-1 pr-3">部品・分類・項目</th>
                                <th class="py-1 pr-3">判型・色数</th>
                                <th class="py-1 pr-3 text-right">台数</th>
                                <th class="py-1 pr-3 text-right">単価</th>
                                <th class="py-1 pr-3">単価の出どころ</th>
                                <th class="py-1 pr-3 text-right">金額</th>
                                <th class="py-1 text-right">元の金額</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.id" class="border-b align-top" :class="row.use ? '' : 'text-gray-400'">
                                <td class="py-1 pr-2"><input v-model="row.use" type="checkbox" class="rounded border-gray-300" /></td>
                                <td class="py-1 pr-3">
                                    <div v-if="row.part_name">{{ row.part_name }}</div>
                                    <div>{{ row.category }} / {{ row.item_name }}</div>
                                    <div v-if="row.remarks" class="text-xs text-gray-500">{{ row.remarks }}</div>
                                </td>
                                <td class="whitespace-nowrap py-1 pr-3">{{ row.format_size }} / {{ row.color_count }}色</td>
                                <td class="py-1 pr-3 text-right"><input v-model="row.qty" type="number" min="0" step="any" class="w-24 rounded-md border-gray-300 text-right text-sm" /></td>
                                <td class="py-1 pr-3 text-right"><input v-model="row.price" type="number" min="0" step="any" class="w-24 rounded-md border-gray-300 text-right text-sm" /></td>
                                <td class="whitespace-nowrap py-1 pr-3 text-xs">
                                    <div>{{ SOURCE[row.price_source] ?? '元の明細' }}<span v-if="row.price_date">（{{ row.price_date }}）</span></div>
                                    <button v-if="row.newer" type="button" class="text-amber-700 underline" @click="row.price = row.newer.price">
                                        得意先の新しい単価 {{ num(row.newer.price) }}
                                    </button>
                                </td>
                                <td class="whitespace-nowrap py-1 pr-3 text-right">{{ yen(amount(row)) }}</td>
                                <td class="whitespace-nowrap py-1 text-right text-gray-500">{{ yen(row.base_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex flex-wrap justify-end gap-8">
                    <div class="text-right text-gray-600">元の金額<div class="text-lg">{{ yen(base.total) }}</div></div>
                    <div class="text-right text-cyan-800">試算の合計<div class="text-2xl font-bold">{{ yen(total) }}</div></div>
                </div>
            </div>

            <div class="rounded bg-white p-6 shadow">
                <h3 class="mb-3 font-semibold text-gray-800">案件のまとめ方を直す</h3>
                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="mergeSource" class="max-w-md rounded-md border-gray-300 text-sm">
                        <option value="">この案件にまとめる案件を選ぶ</option>
                        <option v-for="j in otherJobs" :key="j.id" :value="j.id">{{ j.name }}（{{ j.count }}回）</option>
                    </select>
                    <button type="button" class="rounded-md border border-cyan-700 px-3 py-2 text-sm text-cyan-700 disabled:opacity-40" :disabled="!mergeSource" @click="merge">まとめる</button>
                </div>
                <div v-if="products.length > 1" class="mt-4">
                    <p class="mb-1 text-sm text-gray-600">別の案件に分ける品名を選んでください。</p>
                    <div class="max-h-48 overflow-auto">
                        <label v-for="[hash, name] in products" :key="hash" class="flex items-center gap-2 text-sm">
                            <input v-model="splitProducts" type="checkbox" :value="hash" class="rounded border-gray-300" />
                            {{ name }}
                        </label>
                    </div>
                    <button type="button" class="mt-2 rounded-md border border-cyan-700 px-3 py-2 text-sm text-cyan-700 disabled:opacity-40" :disabled="!splitProducts.length || splitProducts.length === products.length" @click="split">分ける</button>
                </div>
                <button type="button" class="mt-4 text-sm text-gray-500 underline" @click="reset">自動のまとめ方に戻す</button>
            </div>
        </div>
    </AppLayout>
</template>
