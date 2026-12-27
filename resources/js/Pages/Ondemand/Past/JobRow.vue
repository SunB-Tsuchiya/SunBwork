<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { num, yen } from '../format';

// 案件の1行。押すと、その場で各回と明細とメモが開く
const props = defineProps({
    job: { type: Object, required: true },
    client: { type: Object, required: true },
    last: { type: Array, required: true }, // 絞り込みに合う、直近の回
    note: { type: String, default: '' }, // 行に添える説明(そろそろ来る案件の予想日など)
});

const open = ref(false);
const chosen = ref(null);
const detail = ref(null);
const loading = ref(false);
const failed = ref(false);
const draft = ref('');
const saving = ref(false);
const saveMessage = ref('');

const ref_ = computed(() => chosen.value ?? props.last[0]);

async function load() {
    const id = ref_.value;
    loading.value = true;
    failed.value = false;
    detail.value = null;
    try {
        const res = await axios.get(route('ondemand.api.past', { id }));
        if (id === ref_.value) detail.value = res.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
function toggle() {
    open.value = !open.value;
    if (open.value) {
        draft.value = props.job.memo?.note ?? '';
        if (!detail.value) load();
    }
}
watch(ref_, () => open.value && load());

async function saveMemo() {
    saving.value = true;
    saveMessage.value = '';
    try {
        const res = await axios.put(route('ondemand.jobs.note', { client: props.client.id, job: props.job.id }), { note: draft.value });
        props.job.memo = res.data.memo;
        saveMessage.value = '✓ 保存しました';
    } catch {
        saveMessage.value = '保存できませんでした。ページを読み込み直してください。';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="border-b">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 hover:bg-cyan-50">
            <button type="button" class="min-w-[16rem] flex-1 text-left" :aria-expanded="open" @click="toggle">
                <span class="mr-1 text-gray-400">{{ open ? '▼' : '▶' }}</span>
                <span class="font-medium text-gray-900">{{ job.name || '（品名なし）' }}</span>
                <span v-if="job.memo" class="ml-2 rounded bg-amber-100 px-1.5 text-xs text-amber-800">メモあり</span>
                <span class="block pl-5 text-xs text-gray-500">{{ client.name }}<span v-if="note" class="ml-2 text-cyan-800">{{ note }}</span></span>
            </button>
            <span class="w-24 text-sm text-gray-600">{{ last[1] }}</span>
            <span class="w-12 text-right text-sm text-gray-600">{{ job.orders.length }}回</span>
            <span class="w-28 text-right text-sm">{{ yen(last[2]) }}</span>
            <a :href="route('ondemand.sheet', { past: last[0] })" target="_blank" rel="noopener" class="rounded-md bg-cyan-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-cyan-800">この内容で見積</a>
        </div>

        <div v-if="open" class="space-y-3 bg-gray-50 p-4">
            <div v-if="job.memo" class="rounded border-l-4 border-amber-400 bg-amber-50 p-3">
                <div class="text-xs font-semibold text-amber-800">引き継ぎメモ（{{ job.memo.at }} {{ job.memo.by }}）</div>
                <p class="mt-1 whitespace-pre-wrap text-sm text-gray-800">{{ job.memo.note }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-for="o in job.orders.slice(0, 12)" :key="o[0]" type="button" class="rounded-full border px-3 py-1 text-xs" :class="o[0] === ref_ ? 'border-cyan-700 bg-cyan-700 text-white' : 'border-gray-300 bg-white text-gray-700'" @click="chosen = o[0]">
                    {{ o[1] }} {{ o[3] }} {{ yen(o[2]) }}
                </button>
                <Link :href="route('ondemand.jobs.show', { client: client.id, job: job.id })" class="text-xs text-cyan-700 underline">すべての回・試算を見る</Link>
            </div>

            <p v-if="loading" class="text-sm text-gray-500">読み込み中…</p>
            <p v-else-if="failed" class="text-sm text-red-600">明細を読み込めませんでした。</p>
            <template v-else-if="detail">
                <div class="overflow-x-auto rounded bg-white p-2">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-xs text-gray-500">
                                <th class="py-1 pr-3">部品・項目</th><th class="py-1 pr-3">判型</th><th class="py-1 pr-3 text-right">台数</th><th class="py-1 pr-3 text-right">単価</th><th class="py-1 text-right">金額</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(l, i) in detail.lines" :key="i" class="border-b align-top" :class="l.amount ? '' : 'text-gray-400'">
                                <td class="py-1 pr-3"><span v-if="l.part" class="mr-1 text-gray-500">{{ l.part }}</span>{{ l.name }}<div v-if="l.note" class="text-xs text-gray-500">{{ l.note }}</div></td>
                                <td class="py-1 pr-3">{{ l.size }}</td>
                                <td class="py-1 pr-3 text-right">{{ l.qty === '' ? '' : num(Number(l.qty)) }}</td>
                                <td class="py-1 pr-3 text-right">{{ num(l.price) }}</td>
                                <td class="py-1 text-right">{{ yen(l.amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <a :href="route('ondemand.sheet', { past: ref_ })" target="_blank" rel="noopener" class="inline-block rounded-md bg-cyan-700 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-800">選んだ回の内容で見積を作る</a>
            </template>

            <div>
                <label class="text-xs font-semibold text-gray-600">引き継ぎメモ（用紙の手配、納品の注意など。この案件を開く人に表示されます）</label>
                <textarea v-model="draft" rows="3" maxlength="2000" class="mt-1 w-full rounded-md border-gray-300 text-sm"></textarea>
                <div class="flex items-center gap-3">
                    <button type="button" class="rounded-md border border-cyan-700 px-3 py-1 text-sm text-cyan-700 disabled:opacity-40" :disabled="saving || draft === (job.memo?.note ?? '')" @click="saveMemo">{{ saving ? '保存中…' : 'メモを保存' }}</button>
                    <span class="text-sm text-gray-600">{{ saveMessage }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
