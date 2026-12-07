<script setup>
import { computed, onMounted, ref, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';

// 印刷プレビュー（A4縦）。AppLayout を使わない独立レイアウト（ナビを紙に出さないため。Portfolio/View.vue と同じ例外）。
// ページ分けはブラウザ任せにせず、行の高さを測ってこの画面で決める（プレビューと印刷の区切りを一致させるため）。
// セルの修正・行の削除はスケジュール本体に保存する（編集モードと同じ API・同じ権限）。
const props = defineProps({
    routePrefix: { type: String, required: true },
    tables: { type: Array, default: () => [] },
    week: { type: Object, required: true },
});

const DOW = ['日', '月', '火', '水', '木', '金', '土'];
function fmt(ymd, withYear = true) {
    const [y, m, d] = ymd.split('-').map(Number);
    return `${withYear ? y + '/' : ''}${m}/${d}（${DOW[new Date(y, m - 1, d).getDay()]}）`;
}
const weekLabel = computed(() => `${fmt(props.week.start)} 〜 ${fmt(props.week.end, false)}`);
const title = (team) => `情報出版　週間スケジュール　${team.name}　${weekLabel.value}`;

const r = (name, params = {}) => route(`${props.routePrefix}.weekly_schedule.${name}`, params);

// 画面上で書き換えるためのローカルコピー
const data = ref(JSON.parse(JSON.stringify(props.tables)));

// チームの行を1列に並べる。担当のセルは結合しない（結合すると担当者の塊が丸ごと次ページへ送られ、空きが出る）
const flatRows = (t) =>
    t.groups.flatMap((g) => g.rows.map((row, i) => ({ key: row.id, row, name: g.name, personStart: i === 0, group: g })));
const teamRows = computed(() => data.value.map((t) => ({ team: t.team, rows: flatRows(t) })));
const canEditAny = computed(() => teamRows.value.some((t) => t.rows.some((x) => x.row.can_edit)));

// ---- ページ分け ----
const MM = 96 / 25.4; // 1mm の CSS ピクセル数
// 1ページに使える高さ: A4 297mm − 上下余白 8mm×2 − 注記の行 5mm − 余裕 3mm
const PAGE_HEIGHT = (297 - 16 - 5 - 3) * MM;

const measureEl = ref(null);
const pages = ref([]); // [{ team, number, total, rows }]

async function paginate() {
    await nextTick();
    if (!measureEl.value) return;
    const result = [];
    const tables = measureEl.value.querySelectorAll('table');
    teamRows.value.forEach((t, ti) => {
        const table = tables[ti];
        const headHeight = table.querySelector('thead').getBoundingClientRect().height;
        const heights = [...table.querySelectorAll('tbody tr')].map((tr) => tr.getBoundingClientRect().height);
        const chunks = [[]];
        let used = headHeight;
        t.rows.forEach((item, i) => {
            const current = chunks[chunks.length - 1];
            if (current.length > 0 && used + heights[i] > PAGE_HEIGHT) {
                chunks.push([]);
                used = headHeight;
            }
            chunks[chunks.length - 1].push(item);
            used += heights[i];
        });
        chunks.forEach((rows, n) => result.push({ team: t.team, number: n + 1, total: chunks.length, rows }));
    });
    pages.value = result;
}

// チームごとのページ数と、最後のページの行数（少しだけあふれているチームを見つけやすくする）
const summary = computed(() =>
    pages.value
        .filter((p) => p.number === p.total)
        .map((p) => ({ id: p.team.id, name: p.team.name, total: p.total, last: p.rows.length })),
);

// ---- その場の編集 ----
const editing = ref(null); // { id, field, value }
const status = ref({ text: '', error: false });
let pending = Promise.resolve();

const vFocus = { mounted: (el) => el.focus() };
const isEditing = (row, field) => editing.value?.id === row.id && editing.value.field === field;

function startEdit(row, field) {
    if (!row.can_edit || isEditing(row, field)) return;
    editing.value = { id: row.id, field, value: row[field] ?? '' };
}

// 一覧画面（別タブ）に変更を知らせる
function notifyChanged() {
    try {
        localStorage.setItem('weekly_schedule_changed', String(Date.now()));
    } catch {
        // 保存領域が使えない場合は、一覧側の再読み込みに任せる
    }
}

function save(item, payload) {
    status.value = { text: '保存中…', error: false };
    pending = pending.then(async () => {
        try {
            const res = await window.axios.put(r('rows.update', { row: item.row.id }), payload);
            const i = item.group.rows.findIndex((x) => x.id === item.row.id);
            if (i >= 0) item.group.rows.splice(i, 1, res.data.row);
            status.value = { text: '保存しました。', error: false };
            notifyChanged();
            await paginate();
        } catch (e) {
            status.value = { text: e.response?.data?.message || '保存に失敗しました。', error: true };
        }
    });
    return pending;
}

function commit(item) {
    const e = editing.value;
    if (!e || e.id !== item.row.id) return;
    editing.value = null;
    if (e.value === (item.row[e.field] ?? '')) return;
    const payload = { [e.field]: e.value };
    // 手入力で文字が変わったら、案件・クライアントとの紐づけは外す（編集モードと同じ）
    if (e.field === 'item_name') payload.project_job_id = null;
    if (e.field === 'client_name') payload.client_id = null;
    save(item, payload);
}

function cancelEdit() {
    editing.value = null;
}

// Enter で確定（備考は改行できるように Enter を使わない）。日本語の変換中は何もしない
function onEnter(event, item) {
    if (event.isComposing || editing.value?.field === 'note') return;
    event.preventDefault();
    commit(item);
}

function toggleNew(item) {
    if (item.row.can_edit) save(item, { is_new: !item.row.is_new });
}

function remove(item) {
    const label = [item.row.client_name, item.row.item_name].filter(Boolean).join(' / ') || '（空の行）';
    if (!window.confirm(`この行をスケジュールから削除します。翌週にもコピーされなくなります。\n\n${item.name}：${label}`)) return;
    status.value = { text: '削除中…', error: false };
    pending = pending.then(async () => {
        try {
            await window.axios.delete(r('rows.destroy', { row: item.row.id }));
            item.group.rows = item.group.rows.filter((x) => x.id !== item.row.id);
            status.value = { text: '削除しました。', error: false };
            notifyChanged();
            await paginate();
        } catch (e) {
            status.value = { text: e.response?.data?.message || '削除に失敗しました。', error: true };
        }
    });
}

// 入力中の内容の保存を待ってから印刷する
async function doPrint() {
    document.activeElement?.blur();
    await pending;
    await nextTick();
    window.print();
}
const doClose = () => window.close();

const COLS = [18, 40, 68, 4, 12, 10, 42]; // mm（合計 194 ＝ 210 − 8×2）
const HEADS = ['担当', 'クライアント', '品目', '★', '営業', '頁数', '備考'];
const FIELDS = ['client_name', 'item_name', 'is_new', 'sales_rep_name', 'page_count', 'note'];

onMounted(async () => {
    await document.fonts?.ready; // 文字の幅が決まってから高さを測る
    await paginate();
});
</script>

<template>
    <Head title="週間スケジュール（印刷プレビュー）" />
    <div class="print-root min-h-screen bg-gray-200 text-black">
        <div class="toolbar sticky top-0 z-10 border-b border-gray-300 bg-white px-4 py-2">
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="rounded bg-indigo-600 px-4 py-1.5 text-sm text-white" @click="doPrint">印刷する</button>
                <button type="button" class="rounded border border-gray-300 px-4 py-1.5 text-sm" @click="doClose">閉じる</button>
                <span v-for="s in summary" :key="s.id" class="rounded bg-gray-100 px-2 py-1 text-sm">
                    {{ s.name }}：<strong>{{ s.total }}ページ</strong>
                    <template v-if="s.total > 1">（{{ s.total }}ページ目は{{ s.last }}行）</template>
                </span>
                <span class="text-sm" :class="status.error ? 'font-bold text-red-600' : 'text-gray-500'">{{ status.text }}</span>
            </div>
            <p v-if="canEditAny" class="mt-1 text-xs text-gray-600">
                セルをクリックすると直せます（欄の外をクリックで保存、Esc で取り消し）。行の右の × で削除します。
                <strong>直した内容はスケジュール本体に保存されます。</strong>
            </p>
            <p class="text-xs text-gray-500">用紙は A4 縦。印刷ダイアログの「倍率」と「余白」は初期設定のままにしてください。</p>
        </div>

        <div class="sheets">
            <section v-for="p in pages" :key="`${p.team.id}-${p.number}`" class="sheet">
                <span class="page-no">{{ p.team.name }} {{ p.number }} / {{ p.total }} ページ</span>
                <table class="sched">
                    <colgroup><col v-for="(w, i) in COLS" :key="i" :style="{ width: `${w}mm` }" /></colgroup>
                    <thead>
                        <tr><th colspan="7" class="title">{{ title(p.team) }}</th></tr>
                        <tr><th v-for="h in HEADS" :key="h">{{ h }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in p.rows" :key="item.key" :class="{ 'person-start': item.personStart }">
                            <td class="who">{{ item.name }}</td>
                            <td
                                v-for="field in FIELDS"
                                :key="field"
                                class="cell"
                                :class="{ editable: item.row.can_edit, c: field === 'is_new', note: field === 'note', last: field === 'note' }"
                                @click="field === 'is_new' ? toggleNew(item) : startEdit(item.row, field)"
                            >
                                <template v-if="field === 'is_new'">{{ item.row.is_new ? '★' : '' }}</template>
                                <template v-else>{{ item.row[field] }}</template>
                                <!-- 入力欄はセルの上に重ねる（入力中に行の高さ＝ページの区切りが動かないように） -->
                                <textarea
                                    v-if="isEditing(item.row, field)"
                                    v-model="editing.value"
                                    v-focus
                                    class="editor print:hidden"
                                    rows="3"
                                    @click.stop
                                    @blur="commit(item)"
                                    @keydown.enter="onEnter($event, item)"
                                    @keydown.esc.prevent="cancelEdit"
                                ></textarea>
                                <button
                                    v-if="field === 'note' && item.row.can_edit"
                                    type="button"
                                    class="del print:hidden"
                                    title="この行を削除"
                                    @mousedown.prevent
                                    @click.stop="remove(item)"
                                >×</button>
                            </td>
                        </tr>
                        <tr v-if="p.rows.length === 0"><td colspan="7" class="c">この週のデータはありません。</td></tr>
                    </tbody>
                </table>
                <p class="legend">★は新規入稿案件</p>
            </section>
        </div>

        <!-- 行の高さを測るための表（画面にも紙にも出さない） -->
        <div ref="measureEl" class="measure" aria-hidden="true">
            <table v-for="t in teamRows" :key="t.team.id" class="sched">
                <colgroup><col v-for="(w, i) in COLS" :key="i" :style="{ width: `${w}mm` }" /></colgroup>
                <thead>
                    <tr><th colspan="7" class="title">{{ title(t.team) }}</th></tr>
                    <tr><th v-for="h in HEADS" :key="h">{{ h }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="item in t.rows" :key="item.key" :class="{ 'person-start': item.personStart }">
                        <td class="who">{{ item.name }}</td>
                        <td v-for="field in FIELDS" :key="field" :class="{ c: field === 'is_new', note: field === 'note' }">
                            <template v-if="field === 'is_new'">{{ item.row.is_new ? '★' : '' }}</template>
                            <template v-else>{{ item.row[field] }}</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<style>
/* A4 縦。余白は 8mm（表の幅は 194mm ＝ 210 − 8×2） */
@page {
    size: A4 portrait;
    margin: 8mm;
}
.print-root .sheets { overflow-x: auto; padding: 6mm 0; }
.print-root .sheet {
    position: relative;
    width: 210mm;
    min-height: 297mm;
    margin: 0 auto 8mm;
    padding: 8mm;
    background: #fff;
    box-shadow: 0 1px 6px rgba(0, 0, 0, 0.25);
}
.print-root .page-no { position: absolute; top: 2mm; right: 8mm; font-size: 7pt; color: #888; }
.print-root .measure { position: absolute; top: 0; left: -10000px; visibility: hidden; }
.print-root .sched {
    width: 194mm;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 7.5pt;
    line-height: 1.25;
}
.print-root .sched th,
.print-root .sched td {
    border: 0.3mm solid #444;
    padding: 1.1mm 1mm 0.9mm;
    vertical-align: middle;
    word-break: break-all;
}
.print-root .sched th {
    background: #eee;
    text-align: left;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
/* 担当は「5文字＋空白」の氏名が1行に収まる幅にしている */
.print-root .sched .who { font-weight: bold; }
.print-root .sched th.title {
    border: none;
    background: #fff;
    padding: 0 0 1mm;
    font-size: 11pt;
}
.print-root .sched tr.person-start td { border-top: 0.8mm solid #000; }
.print-root .sched .c { text-align: center; }
.print-root .sched .note { white-space: pre-wrap; font-size: 6.5pt; line-height: 1.2; }
.print-root .legend { margin-top: 1mm; font-size: 7pt; }

@media screen {
    .print-root .sched td.cell { position: relative; }
    .print-root .sched td.editable { cursor: text; }
    .print-root .sched td.editable:hover { background: #eef2ff; }
    .print-root .sched .editor {
        position: absolute;
        top: -1px;
        left: -1px;
        z-index: 5;
        width: calc(100% + 2px);
        min-width: 45mm;
        border: 2px solid #4f46e5;
        padding: 1mm;
        font-size: 10pt;
        font-weight: normal;
        text-align: left;
    }
    /* 右端の列の入力欄は、左へ広げる */
    .print-root .sched td.last .editor { left: auto; right: -1px; }
    /* 削除ボタンは用紙の右余白に置く */
    .print-root .sched .del {
        position: absolute;
        top: 50%;
        right: -6.5mm;
        transform: translateY(-50%);
        width: 5mm;
        height: 5mm;
        border: 1px solid #fca5a5;
        border-radius: 1mm;
        color: #dc2626;
        font-size: 9pt;
        line-height: 1;
    }
}
@media print {
    .print-root { min-height: 0; background: #fff; }
    .print-root .toolbar,
    .print-root .page-no,
    .print-root .measure { display: none; }
    .print-root .sheets { overflow: visible; padding: 0; }
    .print-root .sheet {
        width: auto;
        min-height: 0;
        margin: 0;
        padding: 0;
        box-shadow: none;
        break-after: page;
    }
    .print-root .sheet:last-child { break-after: auto; }
    .print-root .sched tr { break-inside: avoid; }
}
</style>
