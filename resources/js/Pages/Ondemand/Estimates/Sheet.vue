<script setup>
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';
import PastJobDialog from './PastJobDialog.vue';
import { num, yen } from '../format';

const props = defineProps({
    estimate: { type: Object, default: null },
    draft: { type: Object, default: null },
    options: { type: Object, required: true },
    taxRate: { type: Number, required: true },
    today: { type: String, required: true },
    person: { type: String, default: '' },
});

const SOURCE = { job: '同じ案件', client: '同じ得意先', all: '全体' };
const DRAFT_KEY = 'ondemand.estimate.draft';

let serial = 0;
const newLine = (values = {}) => ({
    key: ++serial,
    label: '', tax_free: false,
    category: '', item_name: '', part_name: '', format_size: '', color_count: '',
    quantity: '', unit_price: '', amount_override: null, note: '',
    manual: false, price_source: null, price_date: null, info: null,
    ...Object.fromEntries(Object.entries(values).filter(([, v]) => v !== null)),
});

const blank = () => ({
    estimate_date: props.today, client_name: '', contact: '', product_name: '', copies: '', person: props.person,
    memo: '', adjustment: '', lines: [newLine(), newLine(), newLine()],
});

const fromSaved = (e) => ({
    ...blank(),
    ...Object.fromEntries(Object.entries(e).filter(([, v]) => v !== null)),
    adjustment: e.adjustment || '',
    lines: e.lines.map((l) => newLine(l)),
});

const fromDraft = (d) => ({
    ...blank(),
    client_name: d.client_name ?? '',
    product_name: d.product_name ?? '',
    lines: d.lines.map((l) => newLine(l)),
});

// 保存前の入力は、ブラウザに控えておく（画面を移っても消えないように）
const restore = () => {
    try {
        const kept = JSON.parse(sessionStorage.getItem(DRAFT_KEY));
        if (kept?.lines) return { ...kept, lines: kept.lines.map((l) => newLine({ ...l, key: undefined })).map((l) => ({ ...l, key: ++serial })) };
    } catch {}
    return blank();
};

const form = ref(props.estimate ? fromSaved(props.estimate) : props.draft ? fromDraft(props.draft) : restore());
watch(() => props.estimate, (e) => e && (form.value = fromSaved(e)));
watch(form, (value) => {
    if (!props.estimate) sessionStorage.setItem(DRAFT_KEY, JSON.stringify(value));
}, { deep: true });

// ---- 選択肢 ----
const uniq = (list) => [...new Set(list.filter((v) => v !== null && v !== ''))];
const categories = computed(() => uniq(props.options.works.map((w) => w.category)));
const works = (line) => props.options.works.filter((w) => !line.category || w.category === line.category);
// 一覧にない値（過去の明細から写したもの）も、選択肢に残す
const withCurrent = (list, current) => (current === '' || current === null || list.includes(current) ? list : [current, ...list]);
const items = (line) => withCurrent(uniq(works(line).map((w) => w.item_name)), line.item_name);
const ofItem = (line) => works(line).filter((w) => !line.item_name || w.item_name === line.item_name);
const sizes = (line) => withCurrent(uniq(ofItem(line).map((w) => w.format_size)), line.format_size);
const colors = (line) =>
    withCurrent(
        uniq(ofItem(line).filter((w) => !line.format_size || w.format_size === line.format_size).map((w) => (w.color_count === null ? null : Number(w.color_count)))).sort((a, b) => a - b),
        line.color_count === '' ? '' : Number(line.color_count),
    );

// ---- 単価 ----
const status = ref('');
const lookup = async (lines, apply = true) => {
    const targets = lines.filter((l) => l.item_name);
    if (!targets.length) return;
    try {
        const { data } = await axios.post(route('ondemand.estimates.prices'), {
            client_name: form.value.client_name,
            rows: targets.map((l) => ({
                category: l.category, item_name: l.item_name, part_name: l.part_name,
                format_size: l.format_size, color_count: l.color_count === '' ? null : l.color_count,
            })),
        });
        targets.forEach((line, i) => {
            const info = data[i];
            line.info = info;
            if (!apply || line.manual) return;
            line.unit_price = info ? info.price : '';
            line.price_source = info?.source ?? null;
            line.price_date = info?.date ?? null;
        });
        status.value = '';
    } catch {
        status.value = '単価を引けませんでした。画面を読み込み直してください。';
    }
};

const onWorkChange = (line, changed) => {
    if (changed === 'category') line.item_name = '';
    if (changed === 'category' || changed === 'item_name') {
        line.format_size = '';
        line.color_count = '';
        const first = ofItem(line)[0];
        if (line.item_name && first) {
            line.category = first.category ?? '';
            // いちばん多い組み合わせを最初に入れる
            line.format_size = first.format_size ?? '';
            line.color_count = first.color_count === null ? '' : Number(first.color_count);
        }
    }
    line.manual = false;
    line.unit_price = '';
    line.price_source = null;
    line.price_date = null;
    line.info = null;
    lookup([line]);
};

const onPriceInput = (line) => {
    line.manual = line.unit_price !== '';
    if (!line.manual) lookup([line]);
};

const refreshAll = () => {
    form.value.lines.forEach((l) => (l.manual = false));
    lookup(form.value.lines);
};

// 単価の欄を選ぶと、根拠を出す
const basis = ref(null);
const showBasis = async (line) => {
    if (!line.info && line.item_name) await lookup([line], false);
    basis.value = line;
};

// ---- 金額 ----
const calc = (l) => Math.round((Number(l.quantity) || 0) * (Number(l.unit_price) || 0));
const amount = (l) => (l.amount_override === null || l.amount_override === '' ? calc(l) : Number(l.amount_override));
const subtotal = computed(() => form.value.lines.reduce((sum, l) => sum + amount(l), 0));
const total = computed(() => subtotal.value + (Number(form.value.adjustment) || 0));
const taxFree = computed(() => form.value.lines.filter((l) => l.tax_free).reduce((sum, l) => sum + amount(l), 0));
// 見積書の「項目」欄。空なら、この内容が出る
const autoLabel = (l) => [l.part_name, l.item_name, l.format_size, Number(l.color_count) ? `${Number(l.color_count)}色` : ''].filter(Boolean).join('　');
const tax = computed(() => Math.round((Math.max(0, total.value - taxFree.value) * props.taxRate) / 100));

const addLine = () => form.value.lines.push(newLine());
const removeLine = (i) => form.value.lines.splice(i, 1);

// ---- 保存・印刷 ----
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const saving = ref(false);
const nullable = (v) => (v === '' ? null : v);
const payload = () => ({
    ...form.value,
    copies: nullable(form.value.copies),
    adjustment: nullable(form.value.adjustment),
    lines: form.value.lines
        .filter((l) => l.label || l.item_name || l.part_name || amount(l))
        .map((l) => ({
            label: l.label, tax_free: l.tax_free,
            category: l.category, item_name: l.item_name, part_name: l.part_name, format_size: l.format_size,
            color_count: nullable(l.color_count), quantity: nullable(l.quantity), unit_price: nullable(l.unit_price),
            amount_override: nullable(l.amount_override), note: l.note, manual: l.manual,
            price_source: l.price_source, price_date: l.price_date,
        })),
});

const save = (after, failed) => {
    saving.value = true;
    const options = {
        preserveScroll: true,
        onSuccess: (page) => {
            sessionStorage.removeItem(DRAFT_KEY);
            after?.(page.props.estimate.id);
        },
        onError: () => failed?.(),
        onFinish: () => (saving.value = false),
    };
    if (props.estimate) router.put(route('ondemand.estimates.update', props.estimate.id), payload(), options);
    else router.post(route('ondemand.estimates.store'), payload(), options);
};

const excel = () => save((id) => (window.location = route('ondemand.estimates.excel', id)));

const print = () => {
    // 保存の後で開くと止められるので、先に窓を作っておく
    const win = window.open('', '_blank');
    save(
        (id) => win && (win.location = route('ondemand.estimates.print', id)),
        () => win?.close(),
    );
};

const reset = () => {
    if (!confirm('入力を消して、新しい見積にします。よいですか？')) return;
    sessionStorage.removeItem(DRAFT_KEY);
    if (props.estimate || props.draft) router.get(route('ondemand.dashboard'));
    else form.value = blank();
};

const pastOpen = ref(false);
const useDraft = (draft) => {
    const filled = form.value.lines.some((l) => l.item_name || l.label);
    if (filled && !confirm('いまの明細を、選んだ仕事の内容に置き換えます。よいですか？')) return;
    const next = fromDraft(draft);
    form.value = { ...form.value, client_name: next.client_name, product_name: next.product_name, lines: next.lines };
    pastOpen.value = false;
};

const button = 'rounded-md border border-cyan-700 px-3 py-1.5 text-sm text-cyan-700 hover:bg-cyan-50 disabled:opacity-40';
const input = 'w-full rounded border-gray-300 px-1.5 py-1 text-sm';
</script>

<template>
    <AppLayout title="Ondemand 見積書" :fluid="true">
        <template #header><h2 class="text-xl font-semibold text-gray-800">見積書</h2></template>

        <div class="rounded bg-white p-4 shadow">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button type="button" :class="button" :disabled="saving" @click="print">印刷 / PDFに保存</button>
                <button type="button" :class="button" :disabled="saving" @click="excel">Excelで出力</button>
                <button type="button" :class="button" @click="reset">新しい見積</button>
                <button type="button" :class="button" @click="pastOpen = true">過去の仕事から作る</button>
                <button type="button" class="rounded-md bg-cyan-700 px-4 py-1.5 text-sm font-semibold text-white disabled:opacity-40" :disabled="saving" @click="save()">保存</button>
                <button type="button" :class="button" @click="refreshAll">単価を引き直す</button>
                <span class="text-sm text-amber-700">{{ status }}</span>
            </div>
            <ul v-if="errors.length" class="mb-3 text-sm text-red-600"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

            <h1 class="mb-3 text-center text-2xl font-semibold tracking-[0.5em]">御見積書</h1>
            <div class="mb-4 grid gap-3 text-sm md:grid-cols-6">
                <label class="md:col-span-2">得意先
                    <input v-model="form.client_name" list="od-clients" :class="input" @change="lookup(form.lines)" />
                </label>
                <label class="md:col-span-1">先方の担当者
                    <input v-model="form.contact" :class="input" placeholder="空なら「御中」" />
                </label>
                <label class="md:col-span-3">品名<input v-model="form.product_name" :class="input" /></label>
                <label>部数<input v-model="form.copies" type="number" min="0" :class="input" /></label>
                <label>日付<input v-model="form.estimate_date" type="date" :class="input" /></label>
                <label>担当<input v-model="form.person" :class="input" /></label>
            </div>
            <datalist id="od-clients"><option v-for="c in options.clients" :key="c" :value="c" /></datalist>
            <datalist id="od-parts"><option v-for="p in options.parts" :key="p" :value="p" /></datalist>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[68rem] table-fixed text-sm">
                    <thead>
                        <tr class="border-b text-left text-gray-600">
                            <th class="w-[10%] py-1">分類</th>
                            <th class="w-[17%]">項目</th>
                            <th class="w-[13%]">部品名</th>
                            <th class="w-[9%]">判型</th>
                            <th class="w-[6%]">色数</th>
                            <th class="w-[8%] text-right">台数</th>
                            <th class="w-[10%] text-right">単価</th>
                            <th class="w-[10%] text-right">金額</th>
                            <th class="w-[14%]">備考</th>
                            <th class="w-[3%]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="(l, i) in form.lines" :key="l.key">
                        <tr class="align-top">
                            <td class="py-1 pr-1">
                                <select v-model="l.category" :class="input" @change="onWorkChange(l, 'category')">
                                    <option value=""></option>
                                    <option v-for="v in withCurrent(categories, l.category)" :key="v" :value="v">{{ v }}</option>
                                </select>
                            </td>
                            <td class="py-1 pr-1">
                                <select v-model="l.item_name" :class="input" @change="onWorkChange(l, 'item_name')">
                                    <option value=""></option>
                                    <option v-for="v in items(l)" :key="v" :value="v">{{ v }}</option>
                                </select>
                            </td>
                            <td class="py-1 pr-1"><input v-model="l.part_name" list="od-parts" :class="input" @change="!l.manual && lookup([l])" /></td>
                            <td class="py-1 pr-1">
                                <select v-model="l.format_size" :class="input" @change="onWorkChange(l, 'format_size')">
                                    <option value=""></option>
                                    <option v-for="v in sizes(l)" :key="v" :value="v">{{ v }}</option>
                                </select>
                            </td>
                            <td class="py-1 pr-1">
                                <select v-model="l.color_count" :class="input" @change="onWorkChange(l, 'color_count')">
                                    <option value=""></option>
                                    <option v-for="v in colors(l)" :key="v" :value="v">{{ v }}</option>
                                </select>
                            </td>
                            <td class="py-1 pr-1"><input v-model="l.quantity" type="number" min="0" step="any" :class="[input, 'text-right']" /></td>
                            <td class="py-1 pr-1">
                                <input v-model="l.unit_price" type="number" min="0" step="any" :class="[input, 'text-right', l.manual ? 'font-semibold text-blue-700' : '']" @input="onPriceInput(l)" @focus="showBasis(l)" />
                                <div class="text-right text-xs text-gray-500">
                                    <span v-if="l.manual">手入力</span>
                                    <span v-else-if="l.price_source">{{ SOURCE[l.price_source] }} {{ l.price_date?.slice(0, 7) }}</span>
                                    <span v-else-if="l.item_name" class="text-amber-700">実績なし</span>
                                </div>
                                <button v-if="!l.manual && l.info?.newer" type="button" class="text-xs text-amber-700 underline" @click="l.unit_price = l.info.newer.price; l.manual = true">
                                    新しい単価 {{ num(l.info.newer.price) }}
                                </button>
                            </td>
                            <td class="py-1 pr-1">
                                <input :value="l.amount_override ?? calc(l)" type="number" step="1" :class="[input, 'text-right', l.amount_override === null ? '' : 'font-semibold text-blue-700']" @change="l.amount_override = $event.target.value === '' ? null : Math.round(Number($event.target.value))" />
                                <button v-if="l.amount_override !== null" type="button" class="block w-full text-right text-xs text-gray-500 underline" @click="l.amount_override = null">台数×単価に戻す</button>
                            </td>
                            <td class="py-1 pr-1">
                                <input v-model="l.note" :class="input" />
                                <label class="mt-1 flex items-center gap-1 text-xs text-gray-600"><input v-model="l.tax_free" type="checkbox" class="rounded border-gray-300" />非課税</label>
                            </td>
                            <td class="py-1 text-center"><button type="button" class="text-gray-400 hover:text-red-600" title="この行を消す" @click="removeLine(i)">×</button></td>
                        </tr>
                        <tr class="border-b">
                            <td class="pb-2 pr-2 text-right text-xs text-gray-500">見積書の項目名</td>
                            <td colspan="6" class="pb-2 pr-1"><input v-model="l.label" :class="input" :placeholder="autoLabel(l) || '送料など、自由に入力できます'" /></td>
                            <td colspan="3"></td>
                        </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <button type="button" :class="[button, 'mt-2']" @click="addLine">＋行</button>

            <div v-if="basis" class="mt-3 rounded border border-cyan-200 bg-cyan-50 p-3 text-sm">
                <div class="flex justify-between gap-4">
                    <b>単価の根拠: {{ basis.category }} / {{ basis.item_name }}</b>
                    <button type="button" class="text-gray-500 underline" @click="basis = null">閉じる</button>
                </div>
                <p v-if="!basis.info">同じ条件の実績がありません。単価を手で入れてください。</p>
                <template v-else>
                    <p>
                        {{ SOURCE[basis.info.source] }}の実績 {{ basis.info.count }}件。単価 {{ num(basis.info.min) }}～{{ num(basis.info.max) }}円。直近は {{ num(basis.info.price) }}円。
                        <span v-if="basis.info.ignored_part">（部品名が同じ実績はないため、部品名を除いて探しました）</span>
                    </p>
                    <table class="mt-1 w-full">
                        <tbody>
                            <tr v-for="(r, i) in basis.info.recent" :key="i" class="border-t border-cyan-100">
                                <td class="whitespace-nowrap pr-3">{{ r.date }}</td>
                                <td class="pr-3">{{ r.client }}</td>
                                <td class="pr-3">{{ r.product }}</td>
                                <td class="whitespace-nowrap pr-3 text-right">{{ num(r.quantity) }}台</td>
                                <td class="whitespace-nowrap text-right">{{ num(r.price) }}円</td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </div>

            <div class="mt-4 flex flex-wrap justify-between gap-6 text-sm">
                <label class="min-w-[18rem] flex-1">社内メモ（見積書には出ません）<textarea v-model="form.memo" rows="6" :class="input"></textarea></label>
                <table class="w-80 self-start">
                    <tbody>
                        <tr class="border-b"><th class="py-1 text-left">小　計</th><td class="text-right">{{ yen(subtotal) }}</td></tr>
                        <tr class="border-b"><th class="py-1 text-left">調　整<span class="block text-xs font-normal text-gray-500">値引きはマイナスで</span></th><td><input v-model="form.adjustment" type="number" step="1" :class="[input, 'text-right']" /></td></tr>
                        <tr v-if="taxFree" class="border-b"><th class="py-1 text-left">うち非課税</th><td class="text-right">{{ yen(taxFree) }}</td></tr>
                        <tr class="border-b"><th class="py-1 text-left">合　計</th><td class="text-right text-lg font-bold">{{ yen(total) }}</td></tr>
                        <tr class="border-b"><th class="py-1 text-left">消費税 {{ taxRate }}%</th><td class="text-right">{{ yen(tax) }}</td></tr>
                        <tr><th class="py-1 text-left">税込価格</th><td class="text-right text-lg">{{ yen(total + tax) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-gray-500">単価は過去の実績からの参考値です。青い数字は手で入れた値です。</p>
        </div>

        <PastJobDialog v-if="pastOpen" @close="pastOpen = false" @use="useDraft" />
    </AppLayout>
</template>
