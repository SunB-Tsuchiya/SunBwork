<script setup>
import { reactive, watch, ref } from 'vue';
import SuggestInput from '@/Components/WeeklySchedule/SuggestInput.vue';
import useToasts from '@/Composables/useToasts';

// 編集モードの1行。項目を離れたとき（blur / チェック変更 / 候補選択）に、変わった項目だけをサーバーへ保存する
const props = defineProps({
    row: { type: Object, required: true },
    teamId: { type: Number, required: true },
    routePrefix: { type: String, required: true },
    // 担当の付け替え候補（チームの管理者のみ渡される）
    movableAssignees: { type: Array, default: () => [] },
    draggable: { type: Boolean, default: false },
});
const emit = defineEmits(['updated', 'deleted', 'duplicated']);

const { showToast } = useToasts();
const FIELDS = ['client_name', 'client_id', 'item_name', 'project_job_id', 'is_new', 'sales_rep_name', 'page_count', 'note'];

const form = reactive({});
const saving = ref(false);
const disabled = () => !props.row.can_edit;

function reset() {
    FIELDS.forEach((k) => (form[k] = props.row[k] ?? (k === 'is_new' ? false : null)));
    form.client_name = props.row.client_name ?? '';
    form.item_name = props.row.item_name ?? '';
}
reset();
watch(() => props.row, reset, { deep: true });

const norm = (v) => (v === undefined || v === '' ? null : v);

// 変わった項目だけを保存する。手入力で文字が変わったら、案件・クライアントとの紐づけは外す
async function flush() {
    if (disabled() || saving.value) return;
    const diff = {};
    FIELDS.forEach((k) => {
        if (norm(form[k]) !== norm(props.row[k])) diff[k] = form[k];
    });
    if (Object.keys(diff).length === 0) return;
    if ('item_name' in diff && !('project_job_id' in diff)) diff.project_job_id = null;
    if ('client_name' in diff && !('client_id' in diff)) diff.client_id = null;
    await send(diff);
}

async function send(payload) {
    saving.value = true;
    try {
        const { data } = await window.axios.put(
            route(`${props.routePrefix}.weekly_schedule.rows.update`, { row: props.row.id }),
            payload,
        );
        emit('updated', data.row);
    } catch (e) {
        showToast(e.response?.data?.message || '保存に失敗しました。', 'error');
        reset();
    } finally {
        saving.value = false;
    }
}

// 案件を選ぶと、クライアント・品目・営業・頁数が一括で入る（案件に紐づけて保存）
function pickItem(it) {
    form.item_name = it.item_name;
    form.project_job_id = it.project_job_id;
    form.client_id = it.client_id ?? null;
    form.client_name = it.client_name ?? form.client_name;
    if (it.sales_rep_name) form.sales_rep_name = it.sales_rep_name;
    if (it.page_count) form.page_count = it.page_count;
    flush();
}
function pickClient(it) {
    form.client_name = it.client_name;
    form.client_id = it.client_id;
    flush();
}
function pickSales(it) {
    form.sales_rep_name = it.sales_rep_name;
    flush();
}

async function toggleNew() {
    form.is_new = !form.is_new;
    await flush();
}

async function remove() {
    if (!window.confirm('この行を削除します。よろしいですか？')) return;
    try {
        await window.axios.delete(route(`${props.routePrefix}.weekly_schedule.rows.destroy`, { row: props.row.id }));
        emit('deleted', props.row.id);
    } catch (e) {
        showToast(e.response?.data?.message || '削除に失敗しました。', 'error');
    }
}

async function duplicate() {
    try {
        const { data } = await window.axios.post(route(`${props.routePrefix}.weekly_schedule.rows.duplicate`, { row: props.row.id }));
        emit('duplicated', data.row);
    } catch (e) {
        showToast(e.response?.data?.message || 'コピーに失敗しました。', 'error');
    }
}

async function changeAssignee(e) {
    const uid = Number(e.target.value);
    if (uid === props.row.user_id) return;
    saving.value = true;
    try {
        const { data } = await window.axios.put(
            route(`${props.routePrefix}.weekly_schedule.rows.update`, { row: props.row.id }),
            { user_id: uid },
        );
        emit('updated', data.row, props.row.user_id); // 旧担当の ID を渡して、画面上で塊を移す
    } catch (err) {
        showToast(err.response?.data?.message || '担当を変更できませんでした。', 'error');
        e.target.value = props.row.user_id;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <tr class="align-top" :class="saving ? 'opacity-60' : ''" :data-row-id="row.id">
        <td class="w-6 border border-gray-300 text-center text-gray-400" :class="draggable ? 'drag-handle cursor-grab' : ''" :title="draggable ? 'ドラッグで並べ替え' : ''">
            {{ draggable ? '⠿' : '' }}
        </td>
        <td class="w-44 border border-gray-300 p-1">
            <SuggestInput v-model="form.client_name" kind="client" :team-id="teamId" :route-prefix="routePrefix" :disabled="disabled()" @select="pickClient" @commit="flush" />
        </td>
        <td class="border border-gray-300 p-1">
            <SuggestInput v-model="form.item_name" kind="item" :team-id="teamId" :route-prefix="routePrefix" :disabled="disabled()" @select="pickItem" @commit="flush" />
            <span v-if="form.project_job_id" class="text-xs text-indigo-600">案件に紐づけ済み</span>
        </td>
        <td class="w-8 border border-gray-300 p-1 text-center">
            <button
                type="button"
                class="text-base leading-none"
                :class="form.is_new ? 'text-red-600' : 'text-gray-300'"
                :disabled="disabled()"
                title="新規入稿案件"
                @click="toggleNew"
            >★</button>
        </td>
        <td class="w-28 border border-gray-300 p-1">
            <SuggestInput v-model="form.sales_rep_name" kind="sales" :team-id="teamId" :route-prefix="routePrefix" :disabled="disabled()" @select="pickSales" @commit="flush" />
        </td>
        <td class="w-20 border border-gray-300 p-1">
            <input v-model="form.page_count" type="text" class="w-full rounded border border-gray-300 px-1.5 py-1 text-sm disabled:bg-gray-100" :disabled="disabled()" @blur="flush" />
        </td>
        <td class="w-72 border border-gray-300 p-1">
            <textarea v-model="form.note" rows="2" class="w-full rounded border border-gray-300 px-1.5 py-1 text-sm disabled:bg-gray-100" :disabled="disabled()" @blur="flush"></textarea>
        </td>
        <td class="w-28 border border-gray-300 p-1 text-xs">
            <div v-if="row.can_edit" class="flex flex-wrap items-center gap-1">
                <button type="button" class="rounded border border-gray-300 px-1.5 py-0.5 hover:bg-gray-50" title="この行をコピー" @click="duplicate">コピー</button>
                <button type="button" class="rounded border border-red-300 px-1.5 py-0.5 text-red-600 hover:bg-red-50" @click="remove">削除</button>
                <select v-if="movableAssignees.length" class="mt-1 w-full rounded border border-gray-300 px-1 py-0.5 text-xs" :value="row.user_id" title="担当を変更" @change="changeAssignee">
                    <option v-for="a in movableAssignees" :key="a.user_id" :value="a.user_id">{{ a.name }}</option>
                </select>
            </div>
            <span v-else class="text-gray-400">閲覧のみ</span>
        </td>
    </tr>
</template>
