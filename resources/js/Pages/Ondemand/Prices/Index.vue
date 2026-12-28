<script setup>
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';
import SuggestInput from '../SuggestInput.vue';
import { num } from '../format';
import { searchKey } from '../search';

// 単価マスター。見積で使うのは「確認済み」だけ
const props = defineProps({
    items: { type: Array, default: () => [] },
    clients: { type: Array, default: () => [] },
    today: { type: String, required: true },
    fromStart: { type: String, required: true },
    paperMonths: { type: Number, required: true },
    paperChoices: { type: Array, required: true },
});

const BANDS = ['1部', '2〜10部', '11〜50部', '51〜100部', '101〜500部', '501〜1,000部', '1,001部以上'];
const STATUS = {
    unchecked: { label: '未確認', class: 'bg-amber-100 text-amber-800' },
    confirmed: { label: '確認済み', class: 'bg-green-100 text-green-800' },
    free: { label: '固定しない', class: 'bg-gray-200 text-gray-600' },
};
const STEADY = { high: '◎', mid: '○', low: '△' };

const category = ref('');
const word = ref('');
const status = ref('');
const mismatchOnly = ref(false);
const selected = ref(new Set());
const busy = ref(false);
const openId = ref(null);

const shortCategory = (name) => name.replace(/^ｵﾝﾃﾞﾏﾝﾄﾞ/, '') || 'その他';
const categories = computed(() => [...new Set(props.items.map((i) => i.category))]);
const rows = computed(() => {
    const words = word.value.split(/[\s　]+/).map(searchKey).filter(Boolean);
    return props.items.filter((i) => (!category.value || i.category === category.value)
        && (!status.value || i.status === status.value)
        && (!mismatchOnly.value || i.mismatchCount)
        && words.every((w) => searchKey(`${i.item}\u0001${i.size}`).includes(w)));
});
const counts = computed(() => Object.fromEntries(Object.keys(STATUS).map((k) => [k, props.items.filter((i) => i.status === k).length])));
const mismatchTotal = computed(() => props.items.filter((i) => i.mismatchCount).length);

// 同じ対象(得意先・部数)ごとに、今日効いている単価
const currentOf = (item) => {
    const map = new Map();
    for (const e of item.entries) {
        const key = `${e.client}|${e.band}`;
        if (e.from <= props.today && !map.has(key)) map.set(key, e); // 新しい順に並んでいる
    }
    return map;
};
const view = (item) => {
    const current = currentOf(item);
    const base = current.get('|-1');
    const all = [...current.values()];
    return {
        price: base?.price,
        from: base?.from,
        bands: all.filter((e) => !e.client && e.band >= 0).length,
        clients: new Set(all.filter((e) => e.client).map((e) => e.client)).size,
        planned: item.entries.filter((e) => e.from > props.today).length,
    };
};
const table = computed(() => rows.value.map((item) => ({ item, ...view(item) })));
const fromLabel = (date) => (!date || date === props.fromStart ? '最初から' : date.replaceAll('-', '/'));
const target = (e) => [e.client || '全得意先', e.band >= 0 ? BANDS[e.band] : '全部数'].join(' / ');

const allChecked = computed(() => rows.value.length > 0 && rows.value.every((i) => selected.value.has(i.id)));
function toggle(id) {
    const next = new Set(selected.value);
    next.has(id) ? next.delete(id) : next.add(id);
    selected.value = next;
}
const toggleAll = () => (selected.value = new Set(allChecked.value ? [] : rows.value.map((i) => i.id)));

const options = { preserveScroll: true, preserveState: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const draft = () => router.post(route('ondemand.master.draft'), {}, options);
function setStatus(ids, value) {
    if (!ids.length || busy.value) return;
    router.post(route('ondemand.master.status'), { ids, status: value }, { ...options, onSuccess: () => (selected.value = new Set()) });
}

// ---- 用紙の単価が参照する期間 ----
const period = (months) => (months === 12 ? '1年' : `${months}か月`);
const setPaperMonths = (months) => months !== props.paperMonths && !busy.value && router.post(route('ondemand.master.paper_months'), { months }, options);
const differs = (r) => r.item.recent && r.price !== undefined && Math.abs(r.item.recent.price - r.price) >= 0.005;

// ---- 1項目の編集 ----
const opened = computed(() => props.items.find((i) => i.id === openId.value) ?? null);
const form = reactive({ kind: 'all', band: 1, client: '', price: '', from: '' });
function open(item) {
    openId.value = item.id;
    Object.assign(form, { kind: 'all', band: 1, client: '', price: '', from: props.today });
}
const canAdd = computed(() => form.price !== '' && !Number.isNaN(Number(form.price)) && form.from && (form.kind !== 'client' || form.client.trim()));
function addEntry() {
    if (!canAdd.value || busy.value) return;
    router.post(route('ondemand.master.entries.store', opened.value.id), {
        client: form.kind === 'client' ? form.client : '',
        band: form.kind === 'band' ? form.band : -1,
        price: Number(form.price),
        from: form.from,
    }, { ...options, onSuccess: () => (form.price = '') });
}
function removeEntry(entry) {
    if (!confirm(`${target(entry)} の ${num(entry.price)}円（${fromLabel(entry.from)}）を消しますか？`)) return;
    router.delete(route('ondemand.master.entries.destroy', [opened.value.id, entry.id]), options);
}

// ---- まとめて値上げ ----
const raising = ref(false);
const raise = reactive({ rate: 5, unit: 1, rounding: 'round', from: '' });
const preview = ref(null);
const raiseError = ref('');
function openRaise() {
    raising.value = true;
    preview.value = null;
    raiseError.value = '';
    raise.from = props.today;
}
async function sendRaise(apply) {
    busy.value = true;
    raiseError.value = '';
    try {
        const { data } = await axios.post(route('ondemand.master.raise'), { ...raise, ids: [...selected.value], apply });
        if (!apply) {
            preview.value = data.changes;
        } else {
            raising.value = false;
            selected.value = new Set();
            router.reload();
        }
    } catch {
        raiseError.value = '処理できませんでした。値上げ率と日付を確認してください。';
    } finally {
        busy.value = false;
    }
}

const chip = (on) => ['rounded-full px-3 py-1 text-xs font-semibold', on ? 'bg-cyan-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'];
const button = 'rounded-lg border border-cyan-300 px-3 py-1.5 text-sm font-semibold text-cyan-800 hover:bg-cyan-50 disabled:opacity-40';
</script>

<template>
    <AppLayout title="単価マスター">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">単価マスター</h2>
        </template>

        <div class="space-y-3">
            <div class="space-y-2 rounded-lg bg-white p-3 shadow">
                <p class="text-sm text-gray-600">見積で使うのは<strong>「確認済み」</strong>の項目だけです。未確認の項目は、過去によく使う単価が入ります。行を押すと単価を直せます。</p>
                <div class="flex flex-wrap items-center gap-2 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <span class="font-semibold">用紙の単価が参照する期間</span>
                    <button v-for="m in paperChoices" :key="m" type="button" :disabled="busy" :class="chip(paperMonths === m)" :aria-pressed="paperMonths === m" @click="setPaperMonths(m)">{{ period(m) }}</button>
                    <span class="text-xs">※ 用紙の単価は、直近{{ period(paperMonths) }}のデータを参照しています。確認済みのマスターの値は、自動では変わりません。</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="category" class="rounded border-gray-300 py-1.5 text-sm">
                        <option value="">すべての区分</option>
                        <option v-for="c in categories" :key="c" :value="c">{{ shortCategory(c) }}</option>
                    </select>
                    <input v-model="word" type="search" placeholder="項目を検索" class="w-64 rounded border-gray-300 py-1.5 text-sm" />
                    <button type="button" :class="chip(!status)" @click="status = ''">すべて {{ items.length }}</button>
                    <button v-for="(s, k) in STATUS" :key="k" type="button" :class="chip(status === k)" @click="status = status === k ? '' : k">{{ s.label }} {{ counts[k] }}</button>
                    <button v-if="mismatchTotal" type="button" :class="chip(mismatchOnly)" @click="mismatchOnly = !mismatchOnly">精算とずれ {{ mismatchTotal }}</button>
                    <button type="button" :disabled="busy" :class="[button, 'ml-auto']" @click="draft">過去データから下書きを作る</button>
                </div>
                <div v-if="selected.size" class="flex flex-wrap items-center gap-2 rounded bg-cyan-50 px-3 py-2">
                    <span class="text-sm font-semibold text-cyan-900">選んだ {{ selected.size }}項目を</span>
                    <button type="button" :disabled="busy" :class="button" @click="setStatus([...selected], 'confirmed')">確認済みにする</button>
                    <button type="button" :disabled="busy" :class="button" @click="setStatus([...selected], 'unchecked')">未確認に戻す</button>
                    <button type="button" :disabled="busy" :class="button" @click="setStatus([...selected], 'free')">固定しない</button>
                    <button type="button" :disabled="busy" :class="button" @click="openRaise">まとめて値上げ</button>
                </div>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500">
                        <tr>
                            <th class="w-10 px-3 py-2"><input type="checkbox" :checked="allChecked" class="rounded text-cyan-700" aria-label="表示中を全部選ぶ" @change="toggleAll" /></th>
                            <th class="px-3 py-2">区分</th>
                            <th class="px-3 py-2">項目</th>
                            <th class="px-3 py-2">判型</th>
                            <th class="px-3 py-2 text-right">単価</th>
                            <th class="px-3 py-2">部数別・得意先別</th>
                            <th class="px-3 py-2">適用開始</th>
                            <th class="whitespace-nowrap px-3 py-2">揃い方</th>
                            <th class="px-3 py-2">状態</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="r in table" :key="r.item.id" class="cursor-pointer hover:bg-cyan-50" @click="open(r.item)">
                            <td class="px-3 py-2" @click.stop><input type="checkbox" :checked="selected.has(r.item.id)" class="rounded text-cyan-700" :aria-label="`${r.item.item} を選ぶ`" @change="toggle(r.item.id)" /></td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ shortCategory(r.item.category) }}</td>
                            <td class="px-3 py-2">{{ r.item.item }}</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ r.item.size }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right font-semibold">
                                {{ r.price === undefined ? '—' : `${num(r.price)}円` }}
                                <span v-if="r.item.paper" class="block text-xs font-normal" :class="differs(r) ? 'rounded bg-amber-100 px-1 text-amber-900' : 'text-gray-500'">
                                    {{ r.item.recent ? `直近${period(paperMonths)}：${num(r.item.recent.price)}円（${r.item.recent.count}件）` : `${period(paperMonths)}の実績なし` }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-gray-600">
                                <span v-if="r.bands" class="mr-2">部数 {{ r.bands }}</span><span v-if="r.clients">得意先 {{ r.clients }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs">
                                {{ fromLabel(r.from) }}<span v-if="r.planned" class="ml-1 rounded bg-blue-100 px-1 text-blue-800">予定あり</span>
                            </td>
                            <td class="px-3 py-2" :title="`直近2年の ${r.item.lines} 行`">{{ STEADY[r.item.steady] }}</td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATUS[r.item.status].class">{{ STATUS[r.item.status].label }}</span>
                                <span v-if="r.item.mismatchCount" class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">ずれ {{ r.item.mismatchCount }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-gray-500">まだ項目がありません。「過去データから下書きを作る」を押してください。</p>
                <p v-else-if="!table.length" class="px-4 py-6 text-center text-sm text-gray-400">当てはまる項目がありません。</p>
            </div>
        </div>

        <Teleport to="body">
            <div v-if="opened" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 px-4 py-10" @click.self="openId = null">
                <div class="w-full max-w-2xl space-y-4 rounded-lg bg-white p-5 shadow-lg">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs text-gray-500">{{ shortCategory(opened.category) }} {{ opened.size }}</p>
                            <h3 class="text-base font-bold text-gray-900">{{ opened.item }}</h3>
                        </div>
                        <button type="button" class="rounded bg-gray-200 px-3 py-1 text-sm" @click="openId = null">閉じる</button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="(s, k) in STATUS" :key="k" type="button" :disabled="busy" :class="chip(opened.status === k)" @click="setStatus([opened.id], k)">{{ s.label }}</button>
                    </div>

                    <p v-if="opened.paper" class="rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        {{ opened.recent ? `直近${period(paperMonths)}の実績でよく使う単価は ${num(opened.recent.price)}円（${opened.recent.count}件）です。` : `直近${period(paperMonths)}の実績はありません。` }}
                    </p>

                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-gray-500"><tr><th class="py-1">対象</th><th class="py-1 text-right">単価</th><th class="py-1 pl-3">適用開始</th><th /></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="e in opened.entries" :key="e.id">
                                <td class="py-1.5">{{ target(e) }}</td>
                                <td class="py-1.5 text-right font-semibold">{{ num(e.price) }}円</td>
                                <td class="py-1.5 pl-3">{{ fromLabel(e.from) }}<span v-if="e.from > today" class="ml-1 text-xs text-blue-700">これから</span></td>
                                <td class="py-1.5 text-right"><button type="button" class="text-xs text-red-600 underline" @click="removeEntry(e)">消す</button></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="space-y-2 rounded border border-cyan-200 bg-cyan-50 p-3">
                        <p class="text-sm font-semibold text-cyan-900">単価を入れる（前の単価は履歴に残ります）</p>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <label v-for="o in [['all', '全体'], ['band', '部数ごと'], ['client', '得意先だけ']]" :key="o[0]" class="flex items-center gap-1"><input v-model="form.kind" type="radio" :value="o[0]" class="text-cyan-700" />{{ o[1] }}</label>
                            <select v-if="form.kind === 'band'" v-model.number="form.band" class="rounded border-gray-300 py-1 text-sm">
                                <option v-for="(b, i) in BANDS" :key="i" :value="i">{{ b }}</option>
                            </select>
                            <SuggestInput v-if="form.kind === 'client'" v-model="form.client" :options="clients" placeholder="得意先" class="w-56" />
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <label class="flex items-center gap-1">単価<input v-model="form.price" inputmode="decimal" class="w-28 rounded border-gray-300 py-1 text-right text-sm" />円</label>
                            <label class="flex items-center gap-1">適用開始<input v-model="form.from" type="date" class="rounded border-gray-300 py-1 text-sm" /></label>
                            <button type="button" :disabled="!canAdd || busy" class="rounded-lg bg-cyan-700 px-4 py-1.5 font-semibold text-white disabled:opacity-40" @click="addEntry">保存する</button>
                        </div>
                    </div>

                    <div v-if="opened.mismatchCount" class="text-sm">
                        <p class="font-semibold text-red-700">精算で違う単価になった行（直近6か月 {{ opened.mismatchCount }}件）</p>
                        <p v-for="(m, i) in opened.mismatches" :key="i" class="text-xs text-gray-600">{{ m.date.replaceAll('-', '/') }} {{ m.client }}　精算 {{ num(m.price) }}円（マスター {{ num(m.master) }}円）</p>
                    </div>
                </div>
            </div>

            <div v-if="raising" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 px-4 py-10" @click.self="raising = false">
                <div class="w-full max-w-2xl space-y-3 rounded-lg bg-white p-5 shadow-lg">
                    <h3 class="text-base font-bold text-gray-900">まとめて値上げ（{{ selected.size }}項目）</h3>
                    <div class="flex flex-wrap items-center gap-3 text-sm" @change="preview = null">
                        <label class="flex items-center gap-1">値上げ率<input v-model.number="raise.rate" type="number" step="0.5" class="w-24 rounded border-gray-300 py-1 text-right text-sm" />％</label>
                        <label class="flex items-center gap-1">端数
                            <select v-model.number="raise.unit" class="rounded border-gray-300 py-1 text-sm">
                                <option :value="0.01">0.01円</option><option :value="0.1">0.1円</option><option :value="1">1円</option><option :value="5">5円</option><option :value="10">10円</option>
                            </select>単位で
                            <select v-model="raise.rounding" class="rounded border-gray-300 py-1 text-sm">
                                <option value="round">四捨五入</option><option value="ceil">切り上げ</option><option value="floor">切り捨て</option>
                            </select>
                        </label>
                        <label class="flex items-center gap-1">適用開始<input v-model="raise.from" type="date" class="rounded border-gray-300 py-1 text-sm" /></label>
                    </div>
                    <p v-if="raiseError" class="text-sm text-red-600">{{ raiseError }}</p>
                    <div v-if="preview" class="max-h-80 overflow-auto rounded border border-gray-200">
                        <table class="w-full text-xs">
                            <thead class="sticky top-0 bg-gray-50 text-left text-gray-500"><tr><th class="px-2 py-1">項目</th><th class="px-2 py-1">対象</th><th class="px-2 py-1 text-right">変更前</th><th class="px-2 py-1 text-right">変更後</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="(c, i) in preview" :key="i">
                                    <td class="px-2 py-1">{{ c.item }} {{ c.size }}</td>
                                    <td class="px-2 py-1">{{ target({ client: c.client_name, band: c.band }) }}</td>
                                    <td class="px-2 py-1 text-right">{{ num(c.before) }}</td>
                                    <td class="px-2 py-1 text-right font-semibold">{{ num(c.after) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded bg-gray-200 px-4 py-2 text-sm" @click="raising = false">やめる</button>
                        <button type="button" :disabled="busy || !raise.rate || !raise.from" :class="button" @click="sendRaise(false)">変更前後を確認</button>
                        <button type="button" :disabled="busy || !preview?.length" class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-40" @click="sendRaise(true)">この内容で反映する</button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
