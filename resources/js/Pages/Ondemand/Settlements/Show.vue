<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    code: { type: String, required: true },
    model: { type: Object, required: true },
    settlement: { type: Object, default: null },
    options: { type: Object, required: true },
});

const REASONS = ['数量の変更', '作業の追加', '作業の変更・取りやめ', '値引き・丸め', 'その他'];
// 出力の色数は、項目名の「色と面」から決まる(過去の精算データの入り方)
const COLOR_COUNT = { '4c/4c': 8, '4c/0c': 4, '1c/1c': 2, '1c/0c': 1, '4c/1c': 5, '1c/4c': 5 };
// 入力用の一覧は、過去の精算データと同じ順
const COLUMNS = ['部品名', '分類', '項目', '備考', '判型', '色数', '台数', '単価', '金額'];

const num = (v) => {
    const x = parseFloat(String(v ?? '').normalize('NFKC').replace(/[,\s]/g, ''));
    return Number.isFinite(x) ? x : 0;
};
const has = (v) => v !== undefined && v !== null && v !== '';
const round = (x) => Math.sign(x) * Math.round(Math.abs(x));
const comma = (x) => x.toLocaleString('ja-JP', { maximumFractionDigits: 2 });
const signed = (x) => (x > 0 ? '+' : '') + comma(x);
const shortName = (label) => label.replace(/^(ｵﾝﾃﾞﾏﾝﾄﾞ|オンデマンド)/, '') || label;
const colorCount = (name) => COLOR_COUNT[String(name).match(/^\dc\/\dc/)?.[0]] || 0;
const amountOf = (r) => (r.removed ? 0 : has(r.over) ? num(r.over) : has(r.price) && has(r.qty) ? round(num(r.qty) * num(r.price)) : 0);

// 見積の1つの案を、精算の行にする。est は比較用に残す元の値
function fromPlan(index) {
    const plan = props.model.plans?.[index] ?? {};
    const rows = [];
    for (const [key, list] of Object.entries(plan)) {
        if (!key.startsWith('分:')) continue;
        for (const r of list) {
            if (!r.name && !has(r.over)) continue;
            const row = {
                category: props.options.categoryOf[r.name] ?? key.slice(2), name: r.name || '', part: r.part || '', size: r.size || '',
                qty: has(r.qty) ? String(r.qty) : '', price: has(r.price) ? String(r.price) : '', over: has(r.over) ? String(r.over) : '',
                note: [r.spec, r.note].filter(Boolean).join(' '), reason: '',
            };
            row.est = { name: row.name, size: row.size, qty: row.qty, price: row.price, amount: amountOf(row) };
            rows.push(row);
        }
    }
    return {
        plan: index, client: plan.client || '', title: plan.title || '', order_number: '', plate_date: '', rows,
        extra: { freight: num(plan.freight?.price), adjust: num(plan.adjust), untaxed: num(plan.untaxed) }, extraDone: false, done: false,
    };
}

const data = ref(props.settlement ? JSON.parse(JSON.stringify(props.settlement)) : fromPlan(props.model.active || 0));
const dirty = ref(!props.settlement);
const message = ref('');
const busy = ref(false);
const canManage = computed(() => usePage().props.auth?.user?.ondemandAccess === 'manage');

function touch() {
    dirty.value = true;
    data.value.done = false;
    message.value = '';
}

// 何が変わったか。理由の初期値もここで決める
function changeOf(r) {
    if (!r.est) return { cls: 'added', reason: '作業の追加' };
    if (r.removed) return { cls: 'removed', reason: '作業の変更・取りやめ' };
    if (num(r.price) !== num(r.est.price) || (has(r.over) && amountOf(r) !== r.est.amount)) return { cls: 'changed', reason: '値引き・丸め' };
    if (num(r.qty) !== num(r.est.qty)) return { cls: 'changed', reason: '数量の変更' };
    if (r.name !== r.est.name || r.size !== r.est.size) return { cls: 'changed', reason: '作業の変更・取りやめ' };
    return null;
}
const reasonOf = (r) => {
    const change = changeOf(r);
    return !change ? '' : r.reasonManual ? r.reason : change.reason;
};
const ROW_CLASS = { changed: 'bg-yellow-50', added: 'bg-green-50', removed: 'bg-red-50 text-red-800' };

const sections = computed(() => props.options.sections.map((s) => s.label));
const sectionLabel = (category) => (sections.value.includes(category) ? category : 'その他');
const itemsOf = (r) => {
    const items = props.options.sections.find((s) => s.label === sectionLabel(r.category))?.items ?? [];
    return r.name && !items.includes(r.name) ? [...items, r.name] : items;
};
const sizesOf = (r) => {
    const sizes = [...new Set(props.options.works.filter((w) => w[0] === r.name).map((w) => w[1]).filter(Boolean))];
    return r.size && !sizes.includes(r.size) ? [...sizes, r.size] : sizes;
};

function changeCategory(r, category) {
    Object.assign(r, { category, name: '', size: '', part: '', price: '', over: '' });
    touch();
}
// 追加した行や項目を変えた行は、直近の単価を入れる
async function changeItem(r, name) {
    Object.assign(r, { name, category: props.options.categoryOf[name] ?? r.category, part: '', over: '', price: '' });
    r.size = props.options.works.find((w) => w[0] === name)?.[1] || '';
    touch();
    if (!name) return;
    const res = await axios.post(route('ondemand.api.prices'), {
        client: data.value.client, rows: [{ category: r.category, item_name: r.name, part_name: r.part, format_size: r.size, quantity: r.qty }],
    });
    if (res.data[0]) r.price = String(res.data[0].master?.price ?? res.data[0].price);
}
function edit(r, key, value) {
    r[key] = value;
    if (key === 'qty' || key === 'price') r.over = '';
    touch();
}
function chooseReason(r, value) {
    r.reason = value;
    r.reasonManual = true;
    touch();
}
function toggle(r, i) {
    if (r.est) r.removed = !r.removed;
    else data.value.rows.splice(i, 1);
    touch();
}
function addRow() {
    data.value.rows.push({ category: sections.value[0] || '', name: '', part: '', size: '', qty: '', price: '', over: '', note: '', reason: '' });
    touch();
}
function changePlan(index) {
    data.value = fromPlan(Number(index));
    dirty.value = true;
}

const extraNames = { freight: '運賃', adjust: '調整', untaxed: '非課税' };
const extraText = computed(() => Object.entries(data.value.extra).filter(([, v]) => v).map(([k, v]) => `${extraNames[k]} ${comma(v)}円`).join('、'));
const estimateTotal = computed(() => data.value.rows.reduce((a, r) => a + (r.est?.amount || 0), 0) + data.value.extra.freight + data.value.extra.adjust);
const actualTotal = computed(() => data.value.rows.reduce((a, r) => a + amountOf(r), 0));
const tax = computed(() => round(actualTotal.value * 0.1));
const byReason = computed(() => {
    const sum = {};
    for (const r of data.value.rows) {
        if (!changeOf(r)) continue;
        const key = reasonOf(r) || '理由が未選択';
        sum[key] = (sum[key] || 0) + amountOf(r) - (r.est?.amount || 0);
    }
    return sum;
});
const blocked = computed(() => {
    if (data.value.rows.some((r) => changeOf(r) && !reasonOf(r))) return '理由が選ばれていない行があります';
    if (extraText.value && !data.value.extraDone) return '運賃・調整などが行に入っていません';
    return data.value.order_number?.trim() && data.value.plate_date ? '' : '確定するには、受注番号とSB下版日を入れてください';
});
const inputRows = computed(() =>
    data.value.rows.filter((r) => !r.removed && (r.name || amountOf(r)))
        .map((r) => [r.part, r.category, r.name, r.note, r.size, colorCount(r.name), num(r.qty), num(r.price), amountOf(r)]),
);

async function save(done) {
    if (done && !confirm('この内容で精算を確定しますか?')) return;
    busy.value = true;
    try {
        const rows = data.value.rows.map((r) => ({ ...r, reason: reasonOf(r) }));
        const { data: result } = await axios.post(route('ondemand.api.settlement.save'), { id: props.code, data: { ...data.value, rows, done } });
        data.value.done = done;
        dirty.value = false;
        const added = { added: '精算を確定し、通算データに追加しました。', excel: '精算を確定しました。この受注番号は Excel の取り込みにあるので、通算データは Excel のほうを使います。' };
        message.value = done ? (added[result.history] ?? '精算を確定しました。') : '下書きを保存しました。';
    } catch (e) {
        alert(e.response?.data?.error || '保存できませんでした。ページを読み込み直してください。');
    } finally {
        busy.value = false;
    }
}
async function copy() {
    const lines = [COLUMNS, ...inputRows.value].map((r) => r.map((v) => String(v).replace(/[\t\r\n]+/g, ' ')).join('\t'));
    await navigator.clipboard.writeText(lines.join('\n'));
    message.value = '一覧をコピーしました。';
}
const print = () => window.print();

// 印刷は入力用の一覧だけ。この画面にいる間だけ有効にする
let style, stopVisit;
const warnUnload = (e) => { if (canManage.value && dirty.value && data.value.rows.some((r) => changeOf(r))) e.preventDefault(); };
onMounted(() => {
    style = document.createElement('style');
    style.textContent = '@media print { @page { size: A4 landscape; margin: 8mm; } body * { visibility: hidden; } '
        + '#od-input, #od-input * { visibility: visible; } #od-input { position: absolute; left: 0; top: 0; width: 100%; box-shadow: none; } }';
    document.head.append(style);
    addEventListener('beforeunload', warnUnload);
    stopVisit = router.on('before', () => !canManage.value || !dirty.value || !data.value.rows.some((r) => changeOf(r)) || confirm('保存していない変更があります。移動しますか?'));
});
onUnmounted(() => {
    style?.remove();
    removeEventListener('beforeunload', warnUnload);
    stopVisit?.();
});
</script>

<template>
    <AppLayout title="Ondemand 精算">
        <template #header><h2 class="text-xl font-semibold text-gray-800">精算　{{ data.client }}　{{ data.title }}</h2></template>

        <div class="space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <Link :href="route('ondemand.settlements.index')" class="text-sm text-cyan-700 underline">← 一覧に戻る</Link>
                <button v-if="canManage" type="button" :disabled="busy" class="rounded-md border border-cyan-700 px-4 py-2 text-sm font-semibold text-cyan-700" @click="save(false)">下書き保存</button>
                <button v-if="canManage" type="button" :disabled="busy || !!blocked || data.done" :title="blocked" class="rounded-md bg-cyan-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-40" @click="save(true)">精算を確定</button>
                <span class="text-sm text-gray-600">状態: {{ data.done ? '確定済み' : !canManage ? (settlement ? '下書き' : '未着手') : dirty ? '未保存' : '下書き' }}{{ canManage ? '' : '（閲覧のみ）' }}</span>
                <span v-if="canManage && blocked" class="text-sm text-amber-700">{{ blocked }}</span>
                <span class="text-sm font-semibold text-cyan-800">{{ message }}</span>
            </div>

            <fieldset :disabled="!canManage" class="min-w-0 rounded bg-white p-4 shadow">
                <p class="mb-3 text-sm text-gray-600">元の見積は変わりません。</p>
                <div class="mb-3 flex flex-wrap items-center gap-4 text-sm">
                    <label>受注No <input :value="data.order_number" type="text" class="rounded-md border-gray-300 text-sm" @change="data.order_number = $event.target.value; touch()" /></label>
                    <label>SB下版日 <input :value="data.plate_date" type="date" class="rounded-md border-gray-300 text-sm" @change="data.plate_date = $event.target.value; touch()" /></label>
                    <label v-if="!settlement && (model.plans?.length ?? 0) > 1">精算する案
                        <select :value="data.plan" class="rounded-md border-gray-300 text-sm" @change="changePlan($event.target.value)">
                            <option v-for="(p, i) in model.plans" :key="i" :value="i">案{{ i + 1 }}（{{ p.size || 'サイズ未定' }} {{ p.copies ? `${p.copies}部` : '' }}）</option>
                        </select>
                    </label>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse text-sm [&_td]:border [&_td]:border-gray-300 [&_td]:px-1.5 [&_td]:py-1 [&_th]:whitespace-nowrap [&_th]:border [&_th]:border-gray-300 [&_th]:bg-gray-100 [&_th]:px-1.5 [&_th]:py-1">
                        <thead>
                            <tr>
                                <th>区分</th><th>項目</th><th>部品名</th><th>判型</th><th>見積 数量</th><th>見積 単価</th><th>見積 金額</th>
                                <th>精算 数量</th><th>精算 単価</th><th>精算 金額</th><th>差額</th><th>備考</th><th>理由</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in data.rows" :key="i" :class="ROW_CLASS[changeOf(r)?.cls]">
                                <td>
                                    <select :value="sectionLabel(r.category)" class="rounded border-gray-300 py-1 text-sm" @change="changeCategory(r, $event.target.value)">
                                        <option v-for="s in sections" :key="s" :value="s">{{ shortName(s) }}</option>
                                    </select>
                                </td>
                                <td>
                                    <select :value="r.name" class="max-w-[16rem] rounded border-gray-300 py-1 text-sm" @change="changeItem(r, $event.target.value)">
                                        <option value="">—</option>
                                        <option v-for="n in itemsOf(r)" :key="n" :value="n">{{ n }}</option>
                                    </select>
                                </td>
                                <td><input :value="r.part" class="w-28 rounded border-gray-300 py-1 text-sm" @change="edit(r, 'part', $event.target.value)" /></td>
                                <td>
                                    <select :value="r.size" class="rounded border-gray-300 py-1 text-sm" @change="edit(r, 'size', $event.target.value)">
                                        <option value="">—</option>
                                        <option v-for="s in sizesOf(r)" :key="s" :value="s">{{ s === '-' ? '指定なし' : s }}</option>
                                    </select>
                                </td>
                                <td class="bg-gray-50 text-right text-gray-500">{{ r.est ? comma(num(r.est.qty)) : '—' }}</td>
                                <td class="bg-gray-50 text-right text-gray-500">{{ r.est ? comma(num(r.est.price)) : '—' }}</td>
                                <td class="bg-gray-50 text-right text-gray-500">{{ r.est ? comma(r.est.amount) : '—' }}</td>
                                <td><input :value="r.qty" inputmode="decimal" class="w-24 rounded border-gray-300 py-1 text-right text-sm" @change="edit(r, 'qty', $event.target.value)" /></td>
                                <td><input :value="r.price" inputmode="decimal" class="w-24 rounded border-gray-300 py-1 text-right text-sm" @change="edit(r, 'price', $event.target.value)" /></td>
                                <td class="whitespace-nowrap text-right">{{ comma(amountOf(r)) }}</td>
                                <td class="whitespace-nowrap text-right">{{ signed(amountOf(r) - (r.est?.amount || 0)) }}</td>
                                <td><input :value="r.note" class="w-40 rounded border-gray-300 py-1 text-sm" @change="edit(r, 'note', $event.target.value)" /></td>
                                <td>
                                    <select v-if="changeOf(r)" :value="reasonOf(r)" class="rounded border-gray-300 py-1 text-sm" @change="chooseReason(r, $event.target.value)">
                                        <option value="">—</option>
                                        <option v-for="x in REASONS" :key="x" :value="x">{{ x }}</option>
                                    </select>
                                </td>
                                <td>
                                    <button type="button" class="whitespace-nowrap text-sm text-cyan-700 underline" @click="toggle(r, i)">{{ !r.est ? '削除' : r.removed ? '戻す' : '取りやめ' }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="mt-3 rounded-md border border-cyan-700 px-3 py-1.5 text-sm text-cyan-700" @click="addRow">+ 作業を追加</button>

                <div v-if="extraText" class="mt-3 rounded-md border-2 border-amber-500 bg-amber-50 p-3 text-sm">
                    <p>見積の {{ extraText }} は、生産システムの行にありません。行の単価か出荷の行に入れてください。</p>
                    <label class="mt-1 block"><input v-model="data.extraDone" type="checkbox" class="rounded" @change="touch" /> 行に入れました</label>
                </div>

                <table class="mt-4 min-w-[24rem] text-sm [&_td]:border [&_td]:px-3 [&_td]:py-1 [&_td]:text-right [&_th]:border [&_th]:bg-gray-100 [&_th]:px-3 [&_th]:py-1 [&_th]:text-left">
                    <tbody>
                        <tr><th>見積の合計(税抜)</th><td>{{ comma(estimateTotal) }}</td></tr>
                        <tr><th>精算の合計(税抜)</th><td>{{ comma(actualTotal) }}</td></tr>
                        <tr><th>差額</th><td>{{ signed(actualTotal - estimateTotal) }}</td></tr>
                        <tr v-for="(v, k) in byReason" :key="k"><th class="pl-6 font-normal">うち {{ k }}</th><td>{{ signed(v) }}</td></tr>
                        <tr><th>消費税10%</th><td>{{ comma(tax) }}</td></tr>
                        <tr><th>税込</th><td>{{ comma(actualTotal + tax) }}</td></tr>
                    </tbody>
                </table>
            </fieldset>

            <div id="od-input" class="rounded bg-white p-4 shadow">
                <div class="mb-2 flex flex-wrap items-center gap-3">
                    <h3 class="font-semibold text-gray-800">生産システム入力用</h3>
                    <button type="button" class="rounded-md border border-gray-400 px-3 py-1 text-sm print:hidden" @click="copy">コピー</button>
                    <button type="button" class="rounded-md border border-gray-400 px-3 py-1 text-sm print:hidden" @click="print">印刷</button>
                </div>
                <p class="mb-2 flex flex-wrap gap-x-5 text-sm">
                    <span><b>受注No</b> {{ data.order_number || '—' }}</span><span><b>SB下版日</b> {{ data.plate_date || '—' }}</span>
                    <span><b>得意先名</b> {{ data.client || '—' }}</span><span><b>品名</b> {{ data.title || '—' }}</span><span><b>受注金額</b> {{ comma(actualTotal) }}</span>
                </p>
                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse text-sm [&_td]:border [&_td]:border-gray-400 [&_td]:px-2 [&_td]:py-1 [&_th]:border [&_th]:border-gray-400 [&_th]:bg-gray-100 [&_th]:px-2 [&_th]:py-1">
                        <thead><tr><th v-for="c in COLUMNS" :key="c">{{ c }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(row, i) in inputRows" :key="i">
                                <td v-for="(v, j) in row" :key="j" :class="{ 'text-right': j >= 5 }">{{ typeof v === 'number' ? comma(v) : v }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
