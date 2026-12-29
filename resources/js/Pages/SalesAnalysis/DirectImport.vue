<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import SalesAnalysisShell from '@/Components/SalesAnalysis/SalesAnalysisShell.vue';
import { useSalesChart } from '@/Composables/useSalesChart';

// サン・ブレーンの独自受注の取込（SBDIRECT_PLAN1.md §6）。
// 作業明細（企画_2026年_独自.xlsx など）と受注の一覧（SB独自_2026.xlsx）を受注番号でつなぐ。確認してから確定する2段階。
const props = defineProps({
    routePrefix: { type: String, required: true },
    hasCompanySelected: { type: Boolean, default: true },
    supported: { type: Boolean, default: false },
    maxFiles: { type: Number, default: 20 },
    departmentLabels: { type: Object, default: () => ({}) },
    status: { type: Array, default: () => [] },
});

const rn = (name) => `${props.routePrefix}.sales_analysis.${name}`;
const { yen } = useSalesChart();

const status = ref(props.status);
const fileInput = ref(null);
const files = ref([]);
const working = ref(''); // 'preview' | 'store' | ''
const errors = ref([]);
const preview = ref(null);
const done = ref(null);

const reset = () => {
    errors.value = [];
    preview.value = null;
    done.value = null;
};

const onFileChange = (e) => {
    reset();
    files.value = [...e.target.files];
    e.target.value = ''; // 同じファイルを選び直せるようにする
    if (files.value.length > props.maxFiles) {
        errors.value = [`一度に選べるのは${props.maxFiles}ファイルまでです（${files.value.length}ファイル選ばれています）。年を分けて取り込んでください。`];
        files.value = [];
    }
};

const csrf = () => ({ 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') });
const messagesOf = (e, fallback) => {
    const data = e.response?.data;
    if (Array.isArray(data?.errors)) return data.errors;
    if (data?.errors) return Object.values(data.errors).flat();
    return [data?.message || fallback];
};

const runPreview = async () => {
    reset();
    working.value = 'preview';
    const form = new FormData();
    files.value.forEach((f) => form.append('files[]', f));
    try {
        preview.value = (await axios.post(route(rn('direct_import.preview')), form, { headers: csrf() })).data;
    } catch (e) {
        errors.value = messagesOf(e, 'ファイルの確認に失敗しました。');
    } finally {
        working.value = '';
    }
};

const runStore = async () => {
    errors.value = [];
    working.value = 'store';
    try {
        const res = await axios.post(route(rn('direct_import.store')), { preview_token: preview.value.preview_token }, { headers: csrf() });
        done.value = res.data;
        status.value = res.data.status;
        preview.value = null;
        files.value = [];
    } catch (e) {
        errors.value = messagesOf(e, '取込に失敗しました。');
    } finally {
        working.value = '';
    }
};

// 確認が必要な受注。止めはしないが、保存の前に見てもらう
const issueGroups = computed(() => {
    const i = preview.value?.issues;
    if (!i) return [];
    return [
        { key: 'missing_in_ledger', title: '受注の一覧にない受注', note: '金額と出荷日が分からないため、売上に入りません。受注の一覧を取り込むと、自動でつながります。' },
        { key: 'ledger_only', title: '作業明細にない受注', note: '部署が分からないため「部署未定」とし、全部署の合計にだけ入ります。' },
        { key: 'unassigned', title: '部署を決められない受注', note: '複数の部署にあり、どの部署にも金額がありません。「部署未定」とし、全部署の合計にだけ入ります。' },
        { key: 'zero_amount', title: '受注額が0円の受注', note: '0円の受注として入ります。' },
        { key: 'year_mismatch', title: '作業明細と出荷日の年が違う受注', note: '出荷日の年の売上になります。' },
    ].map((g) => ({ ...g, rows: i[g.key] })).filter((g) => g.rows.length);
});

const diffOf = (y) => y.total_amount - y.existing.total_amount;
const fileKind = (f) => (f.kind === 'ledger' ? '受注の一覧' : `作業明細（${f.department_label}）`);
const cellText = (info) => (info ? `${info.order_count.toLocaleString()}件` : '未登録');
</script>

<template>
    <SalesAnalysisShell title="独自受注の読み込み" :route-prefix="routePrefix" active="import_hub">
        <template #actions>
            <Link :href="route(rn('import_hub'))" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-50">← Excel取込に戻る</Link>
        </template>

        <div v-if="!hasCompanySelected" class="rounded bg-white p-6 shadow">
            <p class="text-sm text-gray-500">会社が選択されていません。画面右上の会社切替から対象の会社を選択してください。</p>
        </div>
        <div v-else-if="!supported" class="rounded bg-white p-6 shadow">
            <p class="text-sm text-gray-500">独自受注の読み込みは、サン・ブレーンだけが使えます。</p>
        </div>

        <div v-else class="space-y-4">
            <div class="rounded bg-white p-4 shadow sm:p-6">
                <p class="text-sm text-gray-700">サン・ブレーンが直接受けた案件の売上を取り込みます。次の2種類のファイルを、受注番号でつなぎます。</p>
                <ul class="mt-2 space-y-1 text-xs text-gray-600">
                    <li><b>受注の一覧</b>（例: <span class="font-mono">SB独自_2026.xlsx</span>）: 金額（受注額）と、売上の月（出荷日）に使います。</li>
                    <li><b>作業明細</b>（例: <span class="font-mono">企画_2026年_独自.xlsx</span>）: 部署と、作業の内訳に使います。部署ごとに1ファイルです。</li>
                </ul>
                <p class="mt-2 text-xs text-gray-500">種類・部署・年はファイル名で見分けます。まとめて選べます（一度に{{ maxFiles }}ファイルまで）。一部のファイルだけの差し替えもできます。</p>

                <input ref="fileInput" type="file" accept=".xlsx" multiple class="hidden" @change="onFileChange" />
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="button" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-bold text-gray-700 hover:bg-gray-50 disabled:opacity-40" :disabled="!!working" @click="fileInput?.click()">① ファイルを選ぶ</button>
                    <button type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-40" :disabled="!files.length || !!working || !!preview" @click="runPreview">
                        {{ working === 'preview' ? '確認中...' : '② 内容を確認する' }}
                    </button>
                    <span class="text-sm text-gray-500">{{ files.length ? `${files.length}ファイルを選択中` : 'ファイルが選択されていません' }}</span>
                </div>
                <ul v-if="files.length && !preview" class="mt-2 list-inside list-disc text-xs text-gray-500">
                    <li v-for="f in files" :key="f.name">{{ f.name }}</li>
                </ul>
            </div>

            <div v-if="errors.length" class="rounded bg-red-50 p-4 text-sm text-red-700">
                <p class="font-semibold">取り込めませんでした。何も保存していません。</p>
                <ul class="mt-1 list-inside list-disc text-xs">
                    <li v-for="(m, i) in errors.slice(0, 50)" :key="i">{{ m }}</li>
                </ul>
                <p v-if="errors.length > 50" class="mt-1 text-xs">ほか {{ errors.length - 50 }} 件</p>
            </div>

            <div v-if="done" class="rounded bg-green-50 p-4 text-sm text-green-800">
                <template v-if="done.years.length">取り込みました（{{ done.years.join('・') }}年、受注 {{ done.order_count.toLocaleString() }}件）。</template>
                <template v-else>ファイルを保存しました。つながる受注がまだないため、売上は変わっていません。</template>
            </div>

            <div v-if="preview" class="space-y-4 rounded bg-white p-4 shadow sm:p-6">
                <h3 class="text-sm font-semibold text-gray-900">取り込む内容（まだ保存していません）</h3>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs">
                        <thead><tr class="text-left text-gray-500"><th class="py-1 pr-4">ファイル</th><th class="py-1 pr-4">種類</th><th class="py-1 pr-4 text-right">年</th><th class="py-1 pr-4 text-right">受注</th><th class="py-1">扱い</th></tr></thead>
                        <tbody>
                            <tr v-for="f in preview.files" :key="f.filename" class="border-t">
                                <td class="py-1 pr-4">{{ f.filename }}</td>
                                <td class="py-1 pr-4">{{ fileKind(f) }}</td>
                                <td class="py-1 pr-4 text-right">{{ f.year }}年</td>
                                <td class="py-1 pr-4 text-right tabular-nums">{{ f.order_count.toLocaleString() }}件</td>
                                <td class="py-1">{{ f.is_same_file ? '前回と同じ内容です' : f.replaces ? '登録済みのファイルと差し替え' : '新しく登録' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="preview.years.length" class="overflow-x-auto">
                    <h4 class="mb-1 text-xs font-semibold text-gray-700">独自売上の変化</h4>
                    <table class="min-w-full text-xs tabular-nums">
                        <thead>
                            <tr class="text-right text-gray-500">
                                <th class="py-1 pr-4 text-left">年</th><th class="py-1 pr-4">受注</th><th class="py-1 pr-4">売上</th>
                                <th v-for="d in preview.years[0].departments" :key="d.key" class="py-1 pr-4">{{ d.label }}</th>
                                <th class="py-1 pr-4">今の登録</th><th class="py-1">差</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="y in preview.years" :key="y.year" class="border-t text-right">
                                <td class="py-1 pr-4 text-left font-semibold">{{ y.year }}年</td>
                                <td class="py-1 pr-4">{{ y.order_count.toLocaleString() }}件</td>
                                <td class="py-1 pr-4 font-semibold">{{ yen(y.total_amount) }}</td>
                                <td v-for="d in y.departments" :key="d.key" class="py-1 pr-4">{{ yen(d.amount) }}</td>
                                <td class="py-1 pr-4">{{ y.existing.order_count ? yen(y.existing.total_amount) : '—' }}</td>
                                <td class="py-1">{{ yen(diffOf(y)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-xs text-gray-500">つながる受注がまだないため、売上は変わりません（ファイルは保存され、もう片方を取り込むとつながります）。</p>

                <div v-if="issueGroups.length">
                    <h4 class="mb-1 text-xs font-semibold text-gray-700">確認が必要な受注（登録済みの分も含む）</h4>
                    <details v-for="g in issueGroups" :key="g.key" class="border-t py-2 text-xs">
                        <summary class="cursor-pointer font-semibold text-amber-800">{{ g.title }}: {{ g.rows.length.toLocaleString() }}件</summary>
                        <p class="mt-1 text-gray-500">{{ g.note }}</p>
                        <div class="mt-1 max-h-60 overflow-auto">
                            <table class="min-w-full tabular-nums">
                                <thead><tr class="text-left text-gray-500"><th class="py-1 pr-4">受注No</th><th class="py-1 pr-4">年</th><th class="py-1 pr-4">作業明細の部署</th><th class="py-1 text-right">受注額</th></tr></thead>
                                <tbody>
                                    <tr v-for="r in g.rows" :key="r.order_number" class="border-t">
                                        <td class="py-1 pr-4 font-mono">{{ r.order_number }}</td>
                                        <td class="py-1 pr-4">{{ r.year }}年<span v-if="r.lines_year">（明細は{{ r.lines_year }}年）</span></td>
                                        <td class="py-1 pr-4">{{ r.departments.length ? r.departments.join('・') : '—' }}</td>
                                        <td class="py-1 text-right">{{ r.amount === undefined ? '—' : yen(r.amount) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>

                <button type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-40" :disabled="!!working" @click="runStore">
                    {{ working === 'store' ? '取込中...' : '③ この内容で取り込む' }}
                </button>
            </div>

            <div class="rounded bg-white p-4 shadow sm:p-6">
                <h3 class="mb-2 text-sm font-semibold text-gray-900">今の登録状況</h3>
                <p v-if="!status.length" class="text-xs text-gray-500">独自受注は、まだ登録されていません。</p>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-xs tabular-nums">
                        <thead>
                            <tr class="text-right text-gray-500">
                                <th class="py-1 pr-4 text-left">年</th><th class="py-1 pr-4">受注の一覧</th>
                                <th v-for="(label, key) in departmentLabels" :key="key" class="py-1 pr-4">明細: {{ label }}</th>
                                <th class="py-1 pr-4">売上に入った受注</th><th class="py-1 pr-4">独自売上</th><th class="py-1">うち部署未定</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in status" :key="s.year" class="border-t text-right">
                                <td class="py-1 pr-4 text-left font-semibold">{{ s.year }}年</td>
                                <td class="py-1 pr-4" :class="s.ledger ? '' : 'text-amber-700'">{{ cellText(s.ledger) }}</td>
                                <td v-for="(label, key) in departmentLabels" :key="key" class="py-1 pr-4" :class="s.lines[key] ? '' : 'text-amber-700'">{{ cellText(s.lines[key]) }}</td>
                                <td class="py-1 pr-4">{{ s.order_count.toLocaleString() }}件</td>
                                <td class="py-1 pr-4 font-semibold">{{ yen(s.total_amount) }}</td>
                                <td class="py-1">{{ s.unassigned_count ? `${yen(s.unassigned_amount)}（${s.unassigned_count}件）` : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </SalesAnalysisShell>
</template>
