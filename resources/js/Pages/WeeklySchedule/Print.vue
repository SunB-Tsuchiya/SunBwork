<script setup>
import { computed, onMounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';

// 印刷用ページ（A4縦）。AppLayout を使わない独立レイアウト（ナビを紙に出さないため。Portfolio/View.vue と同じ例外）。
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

// 行がある担当者だけ印刷する
const visible = (t) => t.groups.filter((g) => g.rows.length > 0);

const doPrint = () => window.print();
const doClose = () => window.close();

onMounted(() => nextTick(() => setTimeout(() => window.print(), 400)));
</script>

<template>
    <Head title="週間スケジュール（印刷）" />
    <div class="print-root mx-auto max-w-[210mm] bg-white p-4 text-black">
        <div class="mb-3 flex items-center gap-2 print:hidden">
            <button type="button" class="rounded bg-indigo-600 px-4 py-1.5 text-sm text-white" @click="doPrint">印刷する</button>
            <button type="button" class="rounded border border-gray-300 px-4 py-1.5 text-sm" @click="doClose">閉じる</button>
            <span class="text-xs text-gray-500">用紙: A4 縦（印刷ダイアログで「余白: 標準／なし以外」「背景のグラフィック」はオフで構いません）</span>
        </div>

        <section v-for="t in tables" :key="t.team.id" class="team-page">
            <table class="sched">
                <colgroup>
                    <col style="width: 18mm" /><col style="width: 40mm" /><col style="width: 68mm" /><col style="width: 4mm" />
                    <col style="width: 12mm" /><col style="width: 10mm" /><col style="width: 42mm" />
                </colgroup>
                <!-- thead は各ページに繰り返される。2枚目以降もチームと週が分かるように、見出しも thead に入れる -->
                <thead>
                    <tr><th colspan="7" class="title">情報出版　週間スケジュール　{{ t.team.name }}　{{ weekLabel }}</th></tr>
                    <tr><th>担当</th><th>クライアント</th><th>品目</th><th>★</th><th>営業</th><th>頁数</th><th>備考</th></tr>
                </thead>
                <tbody>
                    <template v-for="g in visible(t)" :key="g.user_id">
                        <!-- 担当のセルは結合しない（結合すると担当者の塊が丸ごと次ページへ送られ、空きが出る） -->
                        <tr v-for="(row, i) in g.rows" :key="row.id" :class="{ 'person-start': i === 0 }">
                            <td class="who">{{ g.name }}</td>
                            <td>{{ row.client_name }}</td>
                            <td>{{ row.item_name }}</td>
                            <td class="c">{{ row.is_new ? '★' : '' }}</td>
                            <td>{{ row.sales_rep_name }}</td>
                            <td>{{ row.page_count }}</td>
                            <td class="note">{{ row.note }}</td>
                        </tr>
                    </template>
                    <tr v-if="visible(t).length === 0"><td colspan="7" class="c">この週のデータはありません。</td></tr>
                </tbody>
            </table>
            <p class="mt-1 text-[7pt]">★は新規入稿案件</p>
        </section>
    </div>
</template>

<style>
/* A4 縦。余白は 8mm（表の幅は 194mm ＝ 210 − 8×2） */
@page {
    size: A4 portrait;
    margin: 8mm;
}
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
.print-root .sched thead { display: table-header-group; }
.print-root .sched tr { break-inside: avoid; }
@media print {
    .print-root { max-width: none; padding: 0; }
    /* チームごとに改ページ（最後のチームの後ろは改ページしない） */
    .print-root .team-page { break-after: page; }
    .print-root .team-page:last-of-type { break-after: auto; }
}
</style>
