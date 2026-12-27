<script setup>
import { PrepressPdfError, preparePrepressUpload } from '@/composables/preparePrepressUpload';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, ref } from 'vue';
import { route } from 'ziggy-js';
import { CARD_COLORS, COLUMNS, statusBadge } from './schedule';

// 伝票の詳細。canManage が false の人は見るだけ
const props = defineProps({
    ticket: { type: Object, required: true },
    statuses: { type: Object, default: () => ({}) },
    workers: { type: Array, default: () => [] },
    colorAssignments: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'changed', 'removed']);

const busy = ref(false);
const memo = ref(props.ticket.memo ?? '');
const pendingFile = ref(null);
const showColorPanel = ref(false);
const dragFrom = ref(null);

const colors = computed(() => [...props.colorAssignments].sort((a, b) => a.sort_order - b.sort_order).filter((a) => CARD_COLORS[a.color_key]));
const workerName = (id) => props.workers.find((u) => u.id === id)?.name ?? null;
const surname = (id) => workerName(id)?.split(/[\s　]+/)[0] ?? null;

async function patch(fields) {
    const id = props.ticket.id;
    try {
        await axios.patch(route('ondemand.tickets.patch', { ticket: id }), fields);
        const extra = 'worker_id' in fields ? { worker: fields.worker_id ? { id: fields.worker_id, name: workerName(fields.worker_id) } : null } : {};
        emit('changed', { id, ...fields, ...extra });
    } catch {
        alert('保存できませんでした。画面を開き直してください。');
    }
}

let memoTimer = null;
function saveMemo() {
    clearTimeout(memoTimer);
    memoTimer = null;
    if (memo.value !== (props.ticket.memo ?? '')) patch({ memo: memo.value });
}
function typeMemo() {
    clearTimeout(memoTimer);
    memoTimer = setTimeout(saveMemo, 800);
}
onBeforeUnmount(() => {
    if (memoTimer) saveMemo();
});

async function remove() {
    if (!confirm(`「${props.ticket.title}」を削除しますか？`)) return;
    busy.value = true;
    try {
        await axios.delete(route('ondemand.tickets.destroy', { ticket: props.ticket.id }));
        emit('removed', props.ticket.id);
    } catch {
        alert('削除に失敗しました。');
    } finally {
        busy.value = false;
    }
}

async function saveImage() {
    if (!pendingFile.value || busy.value) return;
    busy.value = true;
    try {
        const body = new FormData();
        body.append('image', await preparePrepressUpload(pendingFile.value));
        const { data } = await axios.post(route('ondemand.tickets.image', { ticket: props.ticket.id }), body);
        emit('changed', { id: props.ticket.id, image_url: data.image_url, image_path: data.image_path, original_filename: data.original_filename });
        pendingFile.value = null;
    } catch (error) {
        alert(error instanceof PrepressPdfError ? error.message : '画像を保存できませんでした。');
    } finally {
        busy.value = false;
    }
}

const reloadColors = () => router.reload({ only: ['colorAssignments'] });

async function setColorUser(colorKey, userId) {
    const id = userId ? Number(userId) : null;
    if (id && props.colorAssignments.some((a) => a.color_key !== colorKey && a.user_id === id)) {
        alert(`「${workerName(id)}」はすでに別の色に設定されています。`);
        return reloadColors();
    }
    await axios.patch(route('ondemand.board.color.update', { colorKey }), { user_id: id }).catch(() => alert('保存できませんでした。'));
    reloadColors();
}

async function dropColor(target) {
    const from = dragFrom.value;
    dragFrom.value = null;
    if (from === null || from === target) return;
    const list = [...colors.value];
    list.splice(target, 0, ...list.splice(from, 1));
    await axios.post(route('ondemand.board.color.reorder'), { orders: list.map((a, i) => ({ color_key: a.color_key, sort_order: i })) }).catch(() => {});
    reloadColors();
}
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 py-10" @click.self="emit('close')">
            <div class="mx-auto w-full max-w-3xl space-y-4 px-4">
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b bg-gray-50 px-5 py-4">
                        <div class="mb-1 flex flex-wrap gap-1.5">
                            <span :class="statusBadge(ticket.status)" class="rounded-full px-2.5 py-0.5 text-xs font-semibold">{{ statuses[ticket.status] ?? ticket.status }}</span>
                            <span v-if="ticket.is_forecast" class="rounded-full bg-amber-200 px-2.5 py-0.5 text-xs font-bold text-amber-900">予定（受注番号がまだ）</span>
                            <span v-if="ticket.jobcode" class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs text-gray-600"># {{ ticket.jobcode }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-2">
                            <h1 class="min-w-0 flex-1 truncate text-base font-bold text-gray-900">{{ ticket.title }}</h1>
                            <div v-if="canManage && colors.length" class="flex shrink-0 flex-col items-end gap-1">
                                <div class="flex items-end gap-1.5">
                                    <div v-for="a in colors" :key="a.color_key" class="flex flex-col items-center gap-0.5">
                                        <button
                                            type="button" :title="surname(a.user_id) ?? a.color_key"
                                            class="h-5 w-5 rounded-full border-2 transition-transform hover:scale-110"
                                            :class="[CARD_COLORS[a.color_key].swatch, (ticket.card_color ?? 'indigo') === a.color_key ? 'scale-110 border-gray-700' : 'border-white']"
                                            @click="patch({ card_color: a.color_key })"
                                        />
                                        <span v-if="surname(a.user_id)" class="max-w-[2.6rem] truncate text-center text-[9px] leading-none text-gray-500">{{ surname(a.user_id) }}</span>
                                    </div>
                                </div>
                                <button type="button" class="text-[10px] text-gray-400 underline hover:text-gray-600" @click="showColorPanel = !showColorPanel">担当色変更</button>
                            </div>
                        </div>
                        <div v-if="canManage && showColorPanel" class="mt-2 rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
                            <div class="mb-2 text-xs font-semibold text-gray-600">担当色の設定（ドラッグで並び替え可）</div>
                            <div class="flex flex-wrap gap-2">
                                <div
                                    v-for="(a, i) in colors" :key="a.color_key" draggable="true"
                                    class="flex cursor-grab items-center gap-1.5 rounded border border-gray-200 bg-gray-50 px-2 py-1"
                                    @dragstart="dragFrom = i" @dragover.prevent @drop="dropColor(i)"
                                >
                                    <span class="text-xs text-gray-300">⠿</span>
                                    <span class="h-3.5 w-3.5 shrink-0 rounded-full" :class="CARD_COLORS[a.color_key].swatch" />
                                    <select :value="a.user_id ?? ''" class="rounded border-gray-200 py-0.5 pl-1.5 pr-6 text-xs" @change="setColorUser(a.color_key, $event.target.value)">
                                        <option value="">— 未選択 —</option>
                                        <option v-for="u in workers" :key="u.id" :value="u.id">{{ u.name }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <p class="mt-0.5 text-sm text-gray-500">作成者: {{ ticket.user?.name ?? '—' }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 bg-gray-50 px-5 py-3">
                        <button type="button" class="rounded bg-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-300" @click="emit('close')">閉じる</button>
                        <template v-if="canManage">
                            <template v-for="c in COLUMNS" :key="c.key">
                                <button v-if="ticket.status !== c.key" type="button" class="rounded px-3 py-1.5 text-sm font-medium text-white" :class="c.button" @click="patch({ status: c.key })">{{ c.label }}にする</button>
                            </template>
                            <div class="ml-auto flex flex-wrap items-center gap-2">
                                <template v-if="ticket.sheet_code">
                                    <a :href="route('ondemand.sheet', { open: ticket.sheet_code })" target="_blank" rel="noopener" class="rounded border border-cyan-600 px-3 py-1.5 text-sm font-medium text-cyan-700 hover:bg-cyan-50">見積を開く</a>
                                    <a :href="route('ondemand.settlements.show', ticket.sheet_code)" target="_blank" rel="noopener" class="rounded border border-cyan-600 px-3 py-1.5 text-sm font-medium text-cyan-700 hover:bg-cyan-50">精算</a>
                                </template>
                                <a v-if="ticket.forecast_amount != null" :href="route('ondemand.yearly.estimate', ticket.id)" target="_blank" rel="noopener" class="rounded border border-cyan-600 px-3 py-1.5 text-sm font-medium text-cyan-700 hover:bg-cyan-50">前回の内容で見積</a>
                                <a :href="route('ondemand.tickets.edit', { ticket: ticket.id })" class="rounded bg-indigo-500 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-600">編集</a>
                                <button type="button" :disabled="busy" class="rounded bg-red-500 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-600" @click="remove">削除</button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b bg-gray-50 px-5 py-3"><h2 class="text-sm font-semibold text-gray-700">伝票詳細</h2></div>
                    <dl class="divide-y divide-gray-100 px-5 py-2 text-sm">
                        <div class="flex gap-2 py-2"><dt class="shrink-0 font-medium text-gray-500">クライアント</dt><dd>{{ ticket.client_name || '—' }}</dd></div>
                        <div class="flex gap-2 py-2"><dt class="shrink-0 font-medium text-gray-500">担当営業</dt><dd>{{ ticket.sales_rep_entry?.name ?? ticket.sales_rep ?? '—' }}</dd></div>
                        <div class="flex gap-2 py-2"><dt class="shrink-0 font-medium text-gray-500">伝票番号</dt><dd>{{ ticket.jobcode || '—' }}</dd></div>
                        <div class="flex flex-wrap gap-x-6 gap-y-1 py-2">
                            <div class="flex gap-2"><dt class="font-medium text-gray-500">入稿日</dt><dd>{{ ticket.submission_date || '—' }}</dd></div>
                            <div class="flex gap-2"><dt class="font-medium text-gray-500">納品日</dt><dd>{{ ticket.delivery_date || '—' }}</dd></div>
                        </div>
                        <div v-if="canManage && ticket.forecast_amount != null" class="flex gap-2 py-2"><dt class="shrink-0 font-medium text-gray-500">前回の金額</dt><dd>{{ Math.round(ticket.forecast_amount).toLocaleString('ja-JP') }}円</dd></div>
                        <div class="flex items-center gap-2 py-2">
                            <dt class="shrink-0 font-medium text-gray-500">作業者</dt>
                            <dd>
                                <select v-if="canManage" :value="ticket.worker_id ?? ''" class="rounded border-gray-300 py-0.5 pl-2 pr-7 text-xs" @change="patch({ worker_id: $event.target.value ? Number($event.target.value) : null })">
                                    <option value="">— 作業者未選択 —</option>
                                    <option v-for="u in workers" :key="u.id" :value="u.id">{{ u.name }}</option>
                                </select>
                                <span v-else>{{ ticket.worker?.name ?? '—' }}</span>
                            </dd>
                        </div>
                        <div class="py-2">
                            <div class="mb-1 text-xs font-medium text-gray-500">備考</div>
                            <textarea v-if="canManage" v-model="memo" rows="3" placeholder="メモを入力…" class="w-full resize-y rounded border-gray-300 text-xs" @input="typeMemo" @blur="saveMemo" />
                            <p v-else class="whitespace-pre-wrap text-gray-800">{{ ticket.memo || '—' }}</p>
                        </div>
                    </dl>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b bg-gray-50 px-5 py-3">
                        <h2 class="text-sm font-semibold text-gray-700">添付画像（伝票画像）</h2>
                        <label v-if="canManage && !pendingFile" class="cursor-pointer rounded border border-cyan-700 px-3 py-1 text-xs font-medium text-cyan-700 hover:bg-cyan-50">
                            {{ ticket.image_url ? '画像を変更' : '画像を登録' }}
                            <input type="file" accept="image/*,.pdf" class="hidden" @change="pendingFile = $event.target.files?.[0] ?? null" />
                        </label>
                    </div>
                    <div v-if="pendingFile" class="space-y-3 px-5 py-4">
                        <p class="text-xs text-gray-600">{{ pendingFile.name }}</p>
                        <div class="flex gap-2">
                            <button type="button" :disabled="busy" class="rounded bg-cyan-700 px-4 py-1.5 text-sm font-semibold text-white disabled:opacity-50" @click="saveImage">{{ busy ? '変換・保存中...' : '保存' }}</button>
                            <button type="button" :disabled="busy" class="rounded border border-gray-300 px-4 py-1.5 text-sm text-gray-600" @click="pendingFile = null">キャンセル</button>
                        </div>
                    </div>
                    <div v-else-if="ticket.image_url" class="px-5 py-4"><img :src="ticket.image_url" :alt="ticket.original_filename ?? '伝票画像'" class="max-w-full rounded border border-gray-200" /></div>
                    <div v-else class="px-5 py-6 text-center text-sm text-gray-400">画像が登録されていません。</div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
