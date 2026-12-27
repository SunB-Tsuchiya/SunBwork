<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';
import { num } from '../format';

// 作業明細の Excel の取り込み。内容を確認してから確定する
defineProps({
    years: { type: Array, default: () => [] },
    importedAt: { type: String, default: null },
    canUndo: { type: Boolean, default: false },
    examples: { type: Array, default: () => [] },
});

const files = ref([]);
const preview = ref(null);
const busy = ref('');
const error = ref('');
const done = ref('');
const over = ref(false);
const input = ref(null);

function choose(list) {
    files.value = [...list].filter((f) => /\.xlsx$/i.test(f.name));
    preview.value = null;
    done.value = '';
    error.value = list.length && !files.value.length ? 'xlsx のファイルを選んでください。' : '';
    if (files.value.length) check();
}
function drop(event) {
    over.value = false;
    if (!busy.value) choose(event.dataTransfer.files);
}
const messageOf = (e, fallback) => e.response?.data?.message || fallback;

async function check() {
    busy.value = 'ファイルを読んでいます…';
    error.value = '';
    try {
        const body = new FormData();
        files.value.forEach((f) => body.append('files[]', f));
        preview.value = (await axios.post(route('ondemand.import.preview'), body)).data;
    } catch (e) {
        error.value = messageOf(e, 'ファイルを読めませんでした。');
    } finally {
        busy.value = '';
    }
}
const missing = computed(() => preview.value?.periods.reduce((a, y) => a + y.missingOrders, 0) ?? 0);

async function store() {
    if (missing.value && !confirm(`今あるデータのうち ${missing.value}件の受注が、ファイルにありません。取り込むと消えます。よいですか？`)) return;
    busy.value = '取り込んでいます…';
    error.value = '';
    try {
        await axios.post(route('ondemand.import.store'), { token: preview.value.token });
        done.value = '取り込みました。';
        preview.value = null;
        files.value = [];
        router.reload();
    } catch (e) {
        error.value = messageOf(e, '取り込みに失敗しました。');
    } finally {
        busy.value = '';
    }
}
function cancel() {
    preview.value = null;
    files.value = [];
}
function undo() {
    if (!confirm('直前の取り込みを取り消して、その前の状態に戻しますか？')) return;
    done.value = '';
    router.post(route('ondemand.import.undo'));
}
</script>

<template>
    <AppLayout title="データ取り込み">
        <template #header><h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">データ取り込み</h2></template>

        <div class="space-y-4">
            <div class="space-y-3 rounded-lg bg-white p-4 shadow">
                <p class="text-sm text-gray-600">
                    会社のシステムから出した<strong>作業明細の Excel</strong> を取り込みます。<strong>ファイル名に書いた期間だけ</strong>を入れ替え、ほかの期間はそのまま残ります。
                    このサイトで確定した精算は、自動で通算データに入ります。同じ受注番号が Excel にあれば、Excel のほうを使います。
                </p>
                <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-gray-700">
                    <p class="font-semibold text-gray-800">ファイル名の付け方</p>
                    <table class="mt-1">
                        <tbody>
                            <tr v-for="(e, i) in examples" :key="e">
                                <td class="pr-4 text-gray-600">{{ ['1年分', '1か月分', '複数の月'][i] }}</td>
                                <td><code class="rounded bg-white px-2 py-0.5 font-mono">{{ e }}</code></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="mt-1 text-xs text-gray-600">月は2けた（08月）。複数の月は「04-09月」のように書きます。SB下版日が期間の外にある行があると、取り込めません。</p>
                </div>
                <div
                    class="cursor-pointer rounded-lg border-2 border-dashed p-6 text-center text-sm"
                    :class="over ? 'border-cyan-600 bg-cyan-50' : 'border-gray-300 text-gray-500'"
                    @click="!busy && input.click()" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop"
                >
                    {{ busy || 'ここに Excel（xlsx）をドラッグするか、押して選びます（何年分でもまとめて）' }}
                    <p v-if="files.length" class="mt-2 text-xs text-gray-700">{{ files.map((f) => f.name).join('、') }}</p>
                    <input ref="input" type="file" accept=".xlsx" multiple class="hidden" @change="choose($event.target.files); $event.target.value = ''" />
                </div>
                <p v-if="error" class="whitespace-pre-line rounded bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
                <p v-if="done" class="rounded bg-green-50 p-3 text-sm text-green-800">✓ {{ done }}</p>

                <div v-if="preview" class="space-y-3 rounded-lg border border-cyan-300 p-3">
                    <p class="text-sm font-semibold text-gray-800">取り込む内容（まだ何も変わっていません）</p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-right text-sm">
                            <thead class="text-xs text-gray-500">
                                <tr><th class="py-1 text-left">期間</th><th>今の受注</th><th>ファイルの受注</th><th>新しく増える</th><th>なくなる</th><th>明細の行</th><th>精算と重なる</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="y in preview.periods" :key="y.name">
                                    <td class="py-1 text-left font-semibold">{{ y.label }}<span class="block text-xs font-normal text-gray-500">{{ y.name }}</span></td>
                                    <td>{{ num(y.currentOrders) }}</td>
                                    <td>{{ num(y.orders) }}</td>
                                    <td class="text-green-700">{{ num(y.newOrders) }}</td>
                                    <td :class="y.missingOrders ? 'font-bold text-red-700' : ''">{{ num(y.missingOrders) }}</td>
                                    <td>{{ num(y.currentLines) }} → {{ num(y.lines) }}</td>
                                    <td>{{ num(y.settled) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="missing" class="rounded bg-red-50 p-2 text-sm text-red-700">今あるデータより受注が少ない期間があります。ファイル名の期間が合っているかを確認してください。</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" :disabled="!!busy" class="rounded bg-gray-200 px-4 py-2 text-sm" @click="cancel">やめる</button>
                        <button type="button" :disabled="!!busy" class="rounded-lg bg-cyan-700 px-5 py-2 text-sm font-semibold text-white hover:bg-cyan-800 disabled:opacity-40" @click="store">この内容で取り込む</button>
                    </div>
                </div>
            </div>

            <div class="rounded-lg bg-white p-4 shadow">
                <div class="mb-2 flex flex-wrap items-center gap-3">
                    <h3 class="font-semibold text-gray-800">今の通算データ</h3>
                    <span v-if="importedAt" class="text-xs text-gray-500">最後の取り込み: {{ importedAt }}</span>
                    <button v-if="canUndo" type="button" class="ml-auto rounded border border-gray-300 px-3 py-1 text-xs text-gray-600" @click="undo">直前の取り込みを取り消す</button>
                </div>
                <table class="w-full text-right text-sm">
                    <thead class="text-xs text-gray-500"><tr><th class="py-1 text-left">年</th><th>受注</th><th>うち精算から</th><th>明細の行</th><th>最後の下版日</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="y in years" :key="y.year">
                            <td class="py-1 text-left font-semibold">{{ y.year }}年</td>
                            <td>{{ num(y.orders) }}</td>
                            <td>{{ num(y.settled) }}</td>
                            <td>{{ num(y.lines) }}</td>
                            <td>{{ y.last.replaceAll('-', '/') }}</td>
                        </tr>
                        <tr v-if="!years.length"><td colspan="5" class="py-4 text-center text-gray-400">まだデータがありません</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
