<script setup>
import { computed, ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import Sortable from 'sortablejs';
import AppLayout from '@/layouts/AppLayout.vue';
import EditRow from '@/Components/WeeklySchedule/EditRow.vue';
import useToasts from '@/Composables/useToasts';

const props = defineProps({
    routePrefix: { type: String, required: true },
    teams: { type: Array, default: () => [] },
    table: { type: Object, default: null },
    week: { type: Object, required: true },
    // 「前週からコピー」の対象（サーバーが同じ規則で計算した、どの週から・誰の分が入るか）
    copy: { type: Object, default: () => ({ source_week: null, names: [] }) },
});

const { showToast } = useToasts();

// ルート名はロール接頭辞つき（AppLayout のロール別ナビのため）
const r = (name, params = {}) => route(`${props.routePrefix}.weekly_schedule.${name}`, params);

const currentTeamId = computed(() => props.table?.team?.id ?? null);

function go(params = {}) {
    router.get(r('index'), { team: currentTeamId.value, week: props.week.start, ...params }, { preserveScroll: true });
}

// 'YYYY-MM-DD' を UTC 変換せずに表示用へ（JST ずれ防止）
const DOW = ['日', '月', '火', '水', '木', '金', '土'];
function fmt(ymd, withYear = true) {
    const [y, m, d] = ymd.split('-').map(Number);
    const dow = DOW[new Date(y, m - 1, d).getDay()];
    return `${withYear ? y + '/' : ''}${m}/${d}（${dow}）`;
}
const weekLabel = computed(() => `${fmt(props.week.start)} 〜 ${fmt(props.week.end, false)}`);

// ---- 画面上のデータ（編集で即時に書き換えるためのローカルコピー）----
const groups = ref([]);
function loadGroups() {
    groups.value = JSON.parse(JSON.stringify(props.table?.groups ?? []));
}
loadGroups();
watch(() => props.table, loadGroups);

const hasRows = computed(() => groups.value.some((g) => g.rows.length > 0));
// 編集できる行・追加できる担当が1つも無い人（閲覧のみ）には、編集モードのボタンを出さない
const canEditAny = computed(() => groups.value.some((g) => g.can_add || g.rows.some((x) => x.can_edit)));
// 担当の付け替え候補（チームの管理者のみ）
const movableAssignees = computed(() =>
    props.table?.can_manage ? groups.value.filter((g) => !g.former).map((g) => ({ user_id: g.user_id, name: g.name })) : [],
);

const editMode = ref(false);
// 編集モードでは、行がなくても追加できる担当者は出す（行を追加するため）
const visibleGroups = computed(() =>
    groups.value.filter((g) => g.rows.length > 0 || (editMode.value && g.can_add)),
);

function findGroup(uid) {
    return groups.value.find((g) => g.user_id === uid);
}

// ---- 印刷プレビュー（別タブ。A4縦）----
// プレビューで直した内容は別タブで保存されるので、知らせを受けたら一覧を読み直す
function onStorage(e) {
    if (e.key === 'weekly_schedule_changed') router.reload({ only: ['table'] });
}
onMounted(() => window.addEventListener('storage', onStorage));
onBeforeUnmount(() => window.removeEventListener('storage', onStorage));

function openPrint(team) {
    window.open(r('print', { team, week: props.week.start }), '_blank');
}

// ---- 前週からコピー ----
const copying = ref(false);
async function copyPrevious() {
    const names = props.copy?.names ?? [];
    if (!props.copy?.source_week || names.length === 0) {
        showToast('コピーできる未入力の担当者がいません。', 'info');
        return;
    }
    const msg =
        `${fmt(props.week.start)} 〜 の週で、まだ予定が入力されていない ${names.length}人 に、` +
        `${fmt(props.copy.source_week)} 〜 の週の内容をコピーします。\n\n` +
        `対象: ${names.join('、')}\n\n` +
        '・すでに入力済みの人の予定は、変わりません。\n・備考もコピーされます。\n\nコピーしますか？';
    if (!window.confirm(msg)) return;
    copying.value = true;
    try {
        const { data } = await window.axios.post(r('copy_previous'), { team_id: currentTeamId.value, week_start: props.week.start });
        if (data.source_week === null) {
            showToast('コピーできる前週のデータがありません。', 'info');
        } else {
            showToast(data.copied > 0 ? `${data.users}人・${data.copied}件をコピーしました。` : 'コピーする行はありませんでした（すでに入力済みか、前週に行がありません）。', data.copied > 0 ? 'success' : 'info');
            router.reload({ only: ['table', 'copy'] });
        }
    } catch (e) {
        showToast(e.response?.data?.message || 'コピーに失敗しました。', 'error');
    } finally {
        copying.value = false;
    }
}

// ---- 行の操作 ----
async function addRow(g) {
    try {
        const { data } = await window.axios.post(r('rows.store'), {
            team_id: currentTeamId.value,
            week_start: props.week.start,
            user_id: g.user_id,
        });
        g.rows.push(data.row);
    } catch (e) {
        showToast(e.response?.data?.message || '行を追加できませんでした。', 'error');
    }
}

function onUpdated(row, oldUserId = null) {
    if (oldUserId !== null && oldUserId !== row.user_id) {
        const from = findGroup(oldUserId);
        if (from) from.rows = from.rows.filter((x) => x.id !== row.id);
        findGroup(row.user_id)?.rows.push(row);
        return;
    }
    const g = findGroup(row.user_id);
    const i = g ? g.rows.findIndex((x) => x.id === row.id) : -1;
    if (i >= 0) g.rows.splice(i, 1, row);
}

function onDeleted(g, id) {
    g.rows = g.rows.filter((x) => x.id !== id);
}

function onDuplicated(g, srcId, row) {
    const i = g.rows.findIndex((x) => x.id === srcId);
    g.rows.splice(i + 1, 0, row);
}

// ---- ドラッグ並べ替え（同じ担当者の中だけ。SortableJS。DOM は Vue が管理するので、移動を戻してからデータを並べ替える）----
const tableEl = ref(null);
let sortables = [];

function revertDom(evt) {
    // 見出し行・追加ボタン行は draggable ではないので、データ行だけで元の位置を求める
    const rows = [...evt.from.children].filter((n) => n.matches('[data-row-id]') && n !== evt.item);
    evt.item.remove();
    const ref = rows[evt.oldDraggableIndex] ?? null;
    if (ref) evt.from.insertBefore(evt.item, ref);
    else if (rows.length) rows[rows.length - 1].after(evt.item);
    else evt.from.appendChild(evt.item);
}

function destroySortables() {
    sortables.forEach((s) => s.destroy());
    sortables = [];
}

function setupSortables() {
    destroySortables();
    if (!editMode.value || !tableEl.value) return;
    tableEl.value.querySelectorAll('[data-group-uid]').forEach((el) => {
        const uid = Number(el.dataset.groupUid);
        const g = findGroup(uid);
        if (!g || !isSortable(g)) return;
        sortables.push(
            Sortable.create(el, {
                animation: 150,
                draggable: '[data-row-id]',
                handle: '.drag-handle',
                ghostClass: 'opacity-40',
                onEnd: async (evt) => {
                    revertDom(evt);
                    if (evt.oldDraggableIndex === evt.newDraggableIndex) return;
                    const list = [...g.rows];
                    const [moved] = list.splice(evt.oldDraggableIndex, 1);
                    list.splice(evt.newDraggableIndex, 0, moved);
                    g.rows = list;
                    try {
                        await window.axios.post(r('rows.reorder'), { ids: list.map((x) => x.id) });
                    } catch (e) {
                        showToast(e.response?.data?.message || '並べ替えを保存できませんでした。', 'error');
                    }
                },
            }),
        );
    });
}

// 2行以上あり、全行を自分が編集できる担当者だけ並べ替えできる
const isSortable = (g) => g.rows.length > 1 && g.rows.every((x) => x.can_edit);

onMounted(() => nextTick(setupSortables));
watch([editMode, () => groups.value.map((g) => g.rows.length).join(',')], () => nextTick(setupSortables));
onBeforeUnmount(destroySortables);
</script>

<template>
    <AppLayout title="週間スケジュール" :fluid="true">
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">週間スケジュール</h2>
        </template>

        <div class="rounded bg-white p-4 shadow sm:p-6">
            <!-- チーム切替 -->
            <div class="mb-4 flex flex-wrap gap-2">
                <button
                    v-for="t in teams"
                    :key="t.id"
                    type="button"
                    class="rounded-md px-4 py-2 text-sm font-medium"
                    :class="t.id === currentTeamId ? 'bg-indigo-600 text-white' : 'border border-gray-300 text-gray-700 hover:bg-gray-50'"
                    @click="go({ team: t.id })"
                >
                    {{ t.name }}
                </button>
            </div>

            <!-- 週ナビ -->
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button type="button" class="rounded border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50" @click="go({ week: week.prev })">◀ 前週</button>
                <button
                    type="button"
                    class="rounded border px-3 py-1.5 text-sm"
                    :class="week.is_this_week ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-gray-300 hover:bg-gray-50'"
                    @click="go({ week: week.this })"
                >
                    今週
                </button>
                <button type="button" class="rounded border border-gray-300 px-3 py-1.5 text-sm hover:bg-gray-50" @click="go({ week: week.next })">翌週 ▶</button>
                <span class="ml-2 text-base font-semibold text-gray-800">{{ weekLabel }}</span>
            </div>

            <div v-if="!table" class="rounded border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">
                表示できるチームがありません。
            </div>

            <template v-else>
                <div class="mb-2 flex flex-wrap items-center gap-3">
                    <p class="text-xs text-gray-500">★は新規入稿案件</p>
                    <button type="button" class="ml-auto rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50" @click="openPrint(currentTeamId)">
                        このチームを印刷プレビュー
                    </button>
                    <button type="button" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50" @click="openPrint('all')">
                        全チームを印刷プレビュー
                    </button>
                    <button
                        v-if="canEditAny && copy.names.length > 0"
                        type="button"
                        class="rounded-md border px-4 py-1.5 text-sm font-medium disabled:opacity-50"
                        :class="hasRows ? 'border-gray-300 text-gray-700 hover:bg-gray-50' : 'border-amber-400 bg-amber-50 text-amber-800 hover:bg-amber-100'"
                        :disabled="copying"
                        @click="copyPrevious"
                    >
                        前週からコピー
                    </button>
                    <button
                        v-if="canEditAny"
                        type="button"
                        class="rounded-md px-4 py-1.5 text-sm font-medium"
                        :class="editMode ? 'bg-gray-700 text-white' : 'border border-indigo-300 bg-indigo-50 text-indigo-700 hover:bg-indigo-100'"
                        @click="editMode = !editMode"
                    >
                        {{ editMode ? '閲覧モードに戻る' : '編集モード' }}
                    </button>
                </div>
                <p v-if="editMode" class="mb-2 text-xs text-gray-500">
                    項目を入力して欄を離れると自動で保存されます。品目に入力すると登録済みの案件が候補に出ます（選ぶとクライアント・営業・頁数も入ります）。
                </p>

                <div ref="tableEl" class="overflow-x-auto">
                    <!-- 閲覧モード: Excel のような罫線表 -->
                    <table v-if="!editMode" class="w-full min-w-[900px] border-collapse border border-gray-400 text-sm">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800">
                                <th class="w-24 border border-gray-400 px-2 py-1 text-left">担当</th>
                                <th class="w-44 border border-gray-400 px-2 py-1 text-left">クライアント</th>
                                <th class="border border-gray-400 px-2 py-1 text-left">品目</th>
                                <th class="w-8 border border-gray-400 px-1 py-1 text-center">★</th>
                                <th class="w-24 border border-gray-400 px-2 py-1 text-left">営業</th>
                                <th class="w-20 border border-gray-400 px-2 py-1 text-left">頁数</th>
                                <th class="w-72 border border-gray-400 px-2 py-1 text-left">備考</th>
                                <th class="w-28 border border-gray-400 px-2 py-1 text-left text-xs font-normal text-gray-500">最終更新</th>
                            </tr>
                        </thead>
                        <tbody v-if="hasRows">
                            <template v-for="g in visibleGroups" :key="g.user_id">
                                <tr v-for="(row, i) in g.rows" :key="row.id" class="align-top">
                                    <td
                                        v-if="i === 0"
                                        :rowspan="g.rows.length"
                                        class="border border-gray-400 bg-gray-50 px-2 py-1 font-medium"
                                    >
                                        {{ g.name }}
                                        <span v-if="g.former" class="block text-xs font-normal text-gray-500">（元メンバー）</span>
                                    </td>
                                    <td class="border border-gray-400 px-2 py-1">{{ row.client_name }}</td>
                                    <td class="border border-gray-400 px-2 py-1">{{ row.item_name }}</td>
                                    <td class="border border-gray-400 px-1 py-1 text-center text-red-600">{{ row.is_new ? '★' : '' }}</td>
                                    <td class="border border-gray-400 px-2 py-1">{{ row.sales_rep_name }}</td>
                                    <td class="border border-gray-400 px-2 py-1">{{ row.page_count }}</td>
                                    <td class="whitespace-pre-wrap border border-gray-400 px-2 py-1">{{ row.note }}</td>
                                    <td class="border border-gray-400 px-2 py-1 text-xs text-gray-500">
                                        <template v-if="row.updated_at">{{ row.updated_at }}<br />{{ row.updated_by_name }}</template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        <tbody v-else>
                            <tr>
                                <td colspan="8" class="border border-gray-400 px-2 py-8 text-center text-gray-500">この週のデータはまだありません。</td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- 編集モード: 担当者ごとに見出し行＋入力行 -->
                    <table v-else class="w-full min-w-[1000px] border-collapse border border-gray-300 text-sm">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800">
                                <th class="w-6 border border-gray-300"></th>
                                <th class="w-44 border border-gray-300 px-2 py-1 text-left">クライアント</th>
                                <th class="border border-gray-300 px-2 py-1 text-left">品目</th>
                                <th class="w-8 border border-gray-300 px-1 py-1 text-center">★</th>
                                <th class="w-28 border border-gray-300 px-2 py-1 text-left">営業</th>
                                <th class="w-20 border border-gray-300 px-2 py-1 text-left">頁数</th>
                                <th class="w-72 border border-gray-300 px-2 py-1 text-left">備考</th>
                                <th class="w-28 border border-gray-300 px-2 py-1 text-left">操作</th>
                            </tr>
                        </thead>
                        <tbody v-for="g in visibleGroups" :key="g.user_id" :data-group-uid="g.user_id">
                            <tr class="bg-indigo-50">
                                <td colspan="8" class="border border-gray-300 px-2 py-1 font-semibold text-gray-800">
                                    {{ g.name }}
                                    <span v-if="g.former" class="ml-1 text-xs font-normal text-gray-500">（元メンバー）</span>
                                </td>
                            </tr>
                            <EditRow
                                v-for="row in g.rows"
                                :key="row.id"
                                :row="row"
                                :team-id="currentTeamId"
                                :route-prefix="routePrefix"
                                :movable-assignees="movableAssignees"
                                :draggable="isSortable(g)"
                                @updated="onUpdated"
                                @deleted="(id) => onDeleted(g, id)"
                                @duplicated="(nr) => onDuplicated(g, row.id, nr)"
                            />
                            <tr v-if="g.can_add">
                                <td colspan="8" class="border border-gray-300 px-2 py-1">
                                    <button type="button" class="rounded border border-indigo-300 px-3 py-0.5 text-xs text-indigo-700 hover:bg-indigo-50" @click="addRow(g)">＋ 行を追加</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
