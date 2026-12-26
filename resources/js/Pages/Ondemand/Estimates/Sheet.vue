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
const DRAFT_KEY = 'ondemand.estimate.draft.v2';
const OTHER = 'その他';
// 最初から欄を出す区分の数（よく使う順）
const OPEN_SECTIONS = 6;
const FREQUENT_ITEMS = 8;

// ---- 選択肢 ----
const uniq = (list) => [...new Set(list.filter((v) => v !== null && v !== ''))];
// works は実績の多い順。区分もその順に並べる
const categories = (() => {
    const counts = new Map();
    for (const w of props.options.works) {
        if (w.category) counts.set(w.category, (counts.get(w.category) ?? 0) + Number(w.n));
    }
    return [...counts.entries()].sort((a, b) => b[1] - a[1]).map(([name]) => name);
})();

const itemsByCategory = Object.fromEntries(
    categories.map((category) => {
        const counts = new Map();
        for (const w of props.options.works) {
            if (w.category === category) counts.set(w.item_name, (counts.get(w.item_name) ?? 0) + Number(w.n));
        }
        const names = [...counts.entries()].sort((a, b) => b[1] - a[1]).map(([name]) => name);
        return [category, {
            frequent: names.slice(0, FREQUENT_ITEMS),
            others: names.slice(FREQUENT_ITEMS).sort((a, b) => a.localeCompare(b, 'ja')),
        }];
    }),
);
const allItems = uniq(props.options.works.map((w) => w.item_name));

const ofItem = (line) => props.options.works.filter(
    (w) => (!line.category || w.category === line.category) && w.item_name === line.item_name,
);
const withCurrent = (list, current) => (current === '' || current === null || list.includes(current) ? list : [current, ...list]);
const sizes = (line) => withCurrent(uniq(ofItem(line).map((w) => w.format_size)), line.format_size);
const colorsOf = (works) => uniq(works.map((w) => (w.color_count === null ? null : Number(w.color_count)))).filter((v) => v > 0).sort((a, b) => a - b);
const colors = (line) => {
    const matched = ofItem(line).filter((w) => !line.format_size || w.format_size === line.format_size);
    return withCurrent(colorsOf(matched), Number(line.color_count) || '');
};
// 選んだ項目で使ったことのある部品名（多い順）
const partsOf = (line) => props.options.parts.filter((p) => !line.item_name || p.item_name === line.item_name).map((p) => p.part_name).slice(0, 50);

// ---- 明細 ----
let serial = 0;
const newLine = (values = {}) => ({
    label: '', tax_free: false,
    category: '', item_name: '', part_name: '', format_size: '', color_count: '',
    quantity: '', unit_price: '', amount_override: null, note: '',
    manual: false, price_source: null, price_date: null, info: null,
    ...Object.fromEntries(Object.entries(values).filter(([, v]) => v !== null)),
    key: ++serial,
});

const blank = () => ({
    estimate_date: props.today, client_name: '', contact: '', product_name: '', copies: '',
    size_label: '', color_label: '', rough: false, person: props.person, memo: '', adjustment: '',
    lines: categories.slice(0, OPEN_SECTIONS).flatMap((category) => [newLine({ category }), newLine({ category })]),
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
        if (kept?.lines) return { ...kept, lines: kept.lines.map((l) => newLine(l)) };
    } catch {}
    return blank();
};

const form = ref(props.estimate ? fromSaved(props.estimate) : props.draft ? fromDraft(props.draft) : restore());
watch(() => props.estimate, (e) => e && (form.value = fromSaved(e)));
watch(form, (value) => {
    if (!props.estimate) sessionStorage.setItem(DRAFT_KEY, JSON.stringify(value));
}, { deep: true });

// ---- 区分 ----
const sectionNames = computed(() => {
    const used = uniq(form.value.lines.map((l) => l.category));
    return [...categories.filter((c) => used.includes(c)), ...used.filter((c) => !categories.includes(c)), OTHER];
});
const linesOf = (name) => form.value.lines.filter((l) => (l.category || OTHER) === name);
const unused = computed(() => categories.filter((c) => !sectionNames.value.includes(c)));
const addLine = (name) => form.value.lines.push(newLine({ category: name === OTHER ? '' : name }));
const removeLine = (line) => form.value.lines.splice(form.value.lines.indexOf(line), 1);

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

const resetPrice = (line) => {
    Object.assign(line, { manual: false, unit_price: '', price_source: null, price_date: null, info: null });
    lookup([line]);
};

const onWorkChange = (line, changed) => {
    if (changed === 'item_name') {
        // 「その他」の欄で項目を選んだら、その区分に移る
        const first = props.options.works.find((w) => w.item_name === line.item_name && (!line.category || w.category === line.category));
        line.category = first?.category ?? line.category;
        line.part_name = '';
        // いちばん多い組み合わせを最初に入れる
        line.format_size = first?.format_size ?? '';
        line.color_count = Number(first?.color_count) || first?.color_count === 0 ? Number(first.color_count) : '';
    }
    if (changed === 'format_size') {
        const list = colors({ ...line, color_count: '' });
        if (!list.includes(Number(line.color_count))) line.color_count = list[0] ?? line.color_count;
    }
    resetPrice(line);
};

const onPriceInput = (line) => {
    line.manual = line.unit_price !== '';
    if (!line.manual) lookup([line]);
};

const refreshAll = () => {
    form.value.lines.forEach((l) => (l.manual = false));
    lookup(form.value.lines);
};

const basis = ref(null);
const showBasis = async (line) => {
    if (!line.info && line.item_name) await lookup([line], false);
    basis.value = line;
};

// ---- 金額 ----
const calc = (l) => Math.round((Number(l.quantity) || 0) * (Number(l.unit_price) || 0));
const amount = (l) => (l.amount_override === null || l.amount_override === '' ? calc(l) : Number(l.amount_override));
const sum = (lines) => lines.reduce((total, l) => total + amount(l), 0);
const subtotal = computed(() => sum(form.value.lines));
const total = computed(() => subtotal.value + (Number(form.value.adjustment) || 0));
const taxFree = computed(() => sum(form.value.lines.filter((l) => l.tax_free)));
const tax = computed(() => Math.round((Math.max(0, total.value - taxFree.value) * props.taxRate) / 100));
// 見積書の「項目」欄。空なら、この内容が出る
const autoLabel = (l) => [l.part_name, l.item_name].filter(Boolean).join('　');

// ---- 保存・出力 ----
const errors = computed(() => Object.values(usePage().props.errors ?? {}));
const saving = ref(false);
const nullable = (v) => (v === '' ? null : v);
const filled = (l) => Boolean(l.label || l.item_name || l.part_name || amount(l));
const payload = () => ({
    ...form.value,
    copies: nullable(form.value.copies),
    adjustment: nullable(form.value.adjustment),
    // 画面の区分の順で保存する
    lines: sectionNames.value.flatMap(linesOf).filter(filled).map((l) => ({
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
    if (form.value.lines.some(filled) && !confirm('いまの明細を、選んだ仕事の内容に置き換えます。よいですか？')) return;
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
                <label class="ml-2 flex items-center gap-1 text-sm"><input v-model="form.rough" type="checkbox" class="rounded border-gray-300" />「概算」と表示する</label>
                <span class="text-sm text-amber-700">{{ status }}</span>
            </div>
            <ul v-if="errors.length" class="mb-3 text-sm text-red-600"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

            <h1 class="mb-3 text-center text-2xl font-semibold tracking-[0.5em]">御見積書</h1>
            <div class="mb-3 grid gap-3 text-sm md:grid-cols-6">
                <label class="md:col-span-2">得意先<input v-model="form.client_name" list="od-clients" :class="input" @change="lookup(form.lines)" /></label>
                <label>先方の担当者<input v-model="form.contact" :class="input" placeholder="空なら「御中」" /></label>
                <label class="md:col-span-3">案件<input v-model="form.product_name" :class="input" /></label>
                <label>部数<input v-model="form.copies" type="number" min="0" :class="input" /></label>
                <label>判型<input v-model="form.size_label" :class="input" /></label>
                <label>色数<input v-model="form.color_label" :class="input" /></label>
                <label>発行日<input v-model="form.estimate_date" type="date" :class="input" /></label>
                <label>担当<input v-model="form.person" :class="input" /></label>
                <div class="text-right">御見積金額（税込）<div class="text-2xl font-bold text-cyan-800">{{ yen(total + tax) }}</div></div>
            </div>
            <datalist id="od-clients"><option v-for="c in options.clients" :key="c" :value="c" /></datalist>

            <section v-for="name in sectionNames" :key="name" class="mb-4 overflow-x-auto rounded border border-gray-200">
                <div class="flex items-center justify-between bg-cyan-50 px-3 py-1.5">
                    <b class="text-sm text-cyan-900">{{ name }}</b>
                    <div class="flex items-center gap-4 text-sm">
                        <span>小計 <b>{{ yen(sum(linesOf(name))) }}</b></span>
                        <button type="button" :class="button" @click="addLine(name)">＋行</button>
                    </div>
                </div>
                <table v-if="linesOf(name).length" class="w-full min-w-[68rem] table-fixed text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500">
                            <th class="w-[21%] px-1">項目</th>
                            <th class="w-[15%]">部品名</th>
                            <th class="w-[10%]">判型</th>
                            <th class="w-[7%]">色数</th>
                            <th class="w-[9%] text-right">数量</th>
                            <th class="w-[11%] text-right">単価</th>
                            <th class="w-[11%] text-right">金額</th>
                            <th class="w-[13%]">備考</th>
                            <th class="w-[3%]"></th>
                        </tr>
                    </thead>
                    <tbody v-for="l in linesOf(name)" :key="l.key" class="border-t border-gray-100">
                        <tr class="align-top">
                            <td class="px-1 py-1">
                                <select v-model="l.item_name" :class="input" @change="onWorkChange(l, 'item_name')">
                                    <option value=""></option>
                                    <template v-if="name !== OTHER && itemsByCategory[name]">
                                        <option v-if="l.item_name && !itemsByCategory[name].frequent.includes(l.item_name) && !itemsByCategory[name].others.includes(l.item_name)" :value="l.item_name">{{ l.item_name }}</option>
                                        <optgroup label="よく使う">
                                            <option v-for="v in itemsByCategory[name].frequent" :key="v" :value="v">{{ v }}</option>
                                        </optgroup>
                                        <optgroup v-if="itemsByCategory[name].others.length" label="そのほか（名前順）">
                                            <option v-for="v in itemsByCategory[name].others" :key="v" :value="v">{{ v }}</option>
                                        </optgroup>
                                    </template>
                                    <template v-else>
                                        <option v-for="v in withCurrent(allItems, l.item_name)" :key="v" :value="v">{{ v }}</option>
                                    </template>
                                </select>
                            </td>
                            <td class="py-1 pr-1">
                                <input v-model="l.part_name" :list="`od-parts-${l.key}`" :class="input" @change="!l.manual && lookup([l])" />
                                <datalist :id="`od-parts-${l.key}`"><option v-for="p in partsOf(l)" :key="p" :value="p" /></datalist>
                            </td>
                            <td class="py-1 pr-1">
                                <select v-if="sizes(l).length" v-model="l.format_size" :class="input" @change="onWorkChange(l, 'format_size')">
                                    <option value=""></option>
                                    <option v-for="v in sizes(l)" :key="v" :value="v">{{ v }}</option>
                                </select>
                            </td>
                            <td class="py-1 pr-1">
                                <select v-if="colors(l).length" v-model="l.color_count" :class="input" @change="onWorkChange(l, 'color_count')">
                                    <option value=""></option>
                                    <option v-if="l.color_count === 0" :value="0">0</option>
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
                                <button v-if="l.amount_override !== null" type="button" class="block w-full text-right text-xs text-gray-500 underline" @click="l.amount_override = null">数量×単価に戻す</button>
                            </td>
                            <td class="py-1 pr-1">
                                <input v-model="l.note" :class="input" />
                                <label class="mt-1 flex items-center gap-1 text-xs text-gray-600"><input v-model="l.tax_free" type="checkbox" class="rounded border-gray-300" />非課税</label>
                            </td>
                            <td class="py-1 text-center"><button type="button" class="text-gray-400 hover:text-red-600" title="この行を消す" @click="removeLine(l)">×</button></td>
                        </tr>
                        <tr v-if="name === OTHER || filled(l)">
                            <td colspan="6" class="px-1 pb-2">
                                <input v-model="l.label" :class="input" :placeholder="autoLabel(l) || '送料など、見積書に出す項目名を入力'" />
                            </td>
                            <td colspan="3" class="pb-2 text-xs text-gray-400">← 見積書に出る項目名</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <div v-if="unused.length" class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-600">区分を追加:</span>
                <button v-for="c in unused" :key="c" type="button" :class="button" @click="addLine(c)">＋{{ c }}</button>
            </div>

            <div v-if="basis" class="fixed bottom-3 left-3 right-3 z-40 max-h-64 overflow-auto rounded border border-cyan-300 bg-cyan-50 p-3 text-sm shadow-lg">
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
                                <td class="whitespace-nowrap pr-3 text-right">数量 {{ num(r.quantity) }}</td>
                                <td class="whitespace-nowrap text-right">{{ num(r.price) }}円</td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </div>

            <div class="mt-4 flex flex-wrap justify-between gap-6 text-sm">
                <label class="min-w-[18rem] flex-1">備考（見積書に出ます）<textarea v-model="form.memo" rows="6" :class="input"></textarea></label>
                <table class="w-80 self-start">
                    <tbody>
                        <tr class="border-b"><th class="py-1 text-left">小　計</th><td class="text-right">{{ yen(subtotal) }}</td></tr>
                        <tr class="border-b"><th class="py-1 text-left">調　整<span class="block text-xs font-normal text-gray-500">値引きはマイナスで</span></th><td><input v-model="form.adjustment" type="number" step="1" :class="[input, 'text-right']" /></td></tr>
                        <tr class="border-b"><th class="py-1 text-left">うち非課税</th><td class="text-right">{{ yen(taxFree) }}</td></tr>
                        <tr class="border-b"><th class="py-1 text-left">消費税 {{ taxRate }}%</th><td class="text-right">{{ yen(tax) }}</td></tr>
                        <tr><th class="py-1 text-left">合計（税込）</th><td class="text-right text-lg font-bold">{{ yen(total + tax) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-gray-500">単価は過去の実績からの参考値です。青い数字は手で入れた値です。空の行は、保存も印刷もされません。</p>
        </div>

        <PastJobDialog v-if="pastOpen" @close="pastOpen = false" @use="useDraft" />
    </AppLayout>
</template>
