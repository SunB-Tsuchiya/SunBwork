<script setup>
import { searchKey } from '@/Pages/Ondemand/search';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

// 伝票の登録: 保存した見積から / 手入力 / CSV一括
const emit = defineEmits(['close']);

const mode = ref('sheet');
const busy = ref(false);
const sheets = ref(null);
const word = ref('');
const rows = ref([]);

axios.get(route('ondemand.api.saved'))
    .then(({ data }) => { sheets.value = data; })
    .catch(() => { sheets.value = []; });

const shownSheets = computed(() => {
    const key = searchKey(word.value);
    return (sheets.value ?? []).filter((s) => !key || searchKey(`${s.client}${s.title}`).includes(key)).slice(0, 100);
});

async function analyze(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    busy.value = true;
    rows.value = [];
    try {
        const body = new FormData();
        body.append('csv', file);
        rows.value = (await axios.post(route('ondemand.tickets.csv.analyze'), body)).data.rows;
        if (!rows.value.length) alert('登録できる行がありませんでした。');
    } catch {
        alert('CSV解析に失敗しました。ファイルを確認してください。');
    } finally {
        busy.value = false;
    }
}

async function importRows() {
    busy.value = true;
    try {
        const { data } = await axios.post(route('ondemand.tickets.csv.import'), {
            rows: rows.value.map(({ jobcode, title, client_name, sales_rep, sales_rep_id }) => ({ jobcode: jobcode || null, title, client_name: client_name || null, sales_rep: sales_rep || null, sales_rep_id })),
        });
        const skipped = data.skipped_dup ? `（伝票番号の重複で${data.skipped_dup}件スキップ）` : '';
        emit('close');
        router.reload({ onSuccess: () => alert(`${data.imported}件の伝票を登録しました。${skipped}`) });
    } catch {
        alert('登録に失敗しました。案件名が空の行がないか確認してください。');
    } finally {
        busy.value = false;
    }
}

const modes = [
    { key: 'sheet', label: '📋 保存した見積から読み込む' },
    { key: 'new', label: '✏️ 手入力' },
    { key: 'csv', label: '📊 CSV一括登録' },
];
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 px-4">
            <div class="flex max-h-[90vh] w-full flex-col rounded-xl bg-white shadow-2xl" :class="rows.length && mode === 'csv' ? 'max-w-4xl' : 'max-w-lg'">
                <div class="flex items-center justify-between border-b px-6 py-4">
                    <h3 class="text-lg font-semibold text-gray-800">伝票登録</h3>
                    <button type="button" class="text-gray-400 hover:text-gray-600" @click="emit('close')">✕</button>
                </div>
                <div class="flex flex-col gap-2 px-6 pt-4">
                    <button
                        v-for="m in modes" :key="m.key" type="button"
                        class="rounded-lg border-2 px-4 py-2.5 text-left text-sm font-medium"
                        :class="mode === m.key ? 'border-cyan-600 bg-cyan-50 text-cyan-800' : 'border-gray-200 text-gray-600 hover:border-gray-300'"
                        @click="mode = m.key"
                    >{{ m.label }}</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-4">
                    <template v-if="mode === 'sheet'">
                        <input v-model="word" type="search" placeholder="クライアント・案件名で絞込" class="w-full rounded-md border-gray-300 text-sm" />
                        <p v-if="sheets === null" class="mt-3 text-sm text-gray-500">読込中...</p>
                        <p v-else-if="!shownSheets.length" class="mt-3 text-sm text-gray-500">保存した見積がありません。</p>
                        <ul class="mt-2 divide-y divide-gray-100">
                            <li v-for="s in shownSheets" :key="s.id">
                                <button type="button" class="w-full px-2 py-2 text-left text-sm hover:bg-cyan-50" @click="router.get(route('ondemand.tickets.create'), { sheet: s.id })">
                                    <span class="font-medium">{{ s.title || '（案件名なし）' }}</span>
                                    <span class="block text-xs text-gray-500">{{ s.client || '—' }}　{{ s.saved_at }}</span>
                                </button>
                            </li>
                        </ul>
                    </template>

                    <div v-else-if="mode === 'new'" class="text-sm text-gray-500">
                        <p>空白の伝票登録フォームに移動します。</p>
                        <button type="button" class="mt-3 rounded-lg bg-cyan-700 px-6 py-2 font-semibold text-white hover:bg-cyan-800" @click="router.get(route('ondemand.tickets.create'))">作成</button>
                    </div>

                    <template v-else>
                        <div class="flex flex-wrap items-center gap-3">
                            <label class="cursor-pointer rounded-lg bg-cyan-700 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-800">
                                CSVファイルを選択
                                <input type="file" accept=".csv,text/csv" class="hidden" @change="analyze" />
                            </label>
                            <a :href="route('ondemand.tickets.csv.sample')" class="text-sm text-cyan-700 underline">サンプルCSV</a>
                            <span v-if="busy" class="text-sm text-gray-500">処理中...</span>
                        </div>
                        <table v-if="rows.length" class="mt-3 w-full border-collapse text-xs">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th v-for="h in ['伝票番号', 'クライアント', '案件名', '担当営業']" :key="h" class="border px-2 py-1 text-left">{{ h }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, i) in rows" :key="i" :class="row.duplicate ? 'bg-gray-100 text-gray-400' : ''">
                                    <td class="border px-2 py-1">{{ row.jobcode || '—' }}<span v-if="row.duplicate" class="ml-1 text-red-500">重複（登録しません）</span></td>
                                    <td class="border px-2 py-1">
                                        <input v-model="row.client_name" class="w-full rounded border-gray-300 py-0.5 text-xs" />
                                        <span v-if="!row.client_known && row.raw_client_name" class="text-[11px] text-amber-600">過去の明細にない名前です</span>
                                        <button v-for="c in row.candidates" :key="c" type="button" class="mr-1 rounded border border-gray-300 px-1 text-[11px]" @click="row.client_name = c; row.client_known = true">{{ c }}</button>
                                    </td>
                                    <td class="border px-2 py-1"><input v-model="row.title" class="w-full rounded border-gray-300 py-0.5 text-xs" /></td>
                                    <td class="border px-2 py-1">{{ row.sales_rep || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <button v-if="rows.length" type="button" :disabled="busy" class="mt-3 rounded-lg bg-cyan-700 px-6 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="importRows">この内容で登録</button>
                    </template>
                </div>
            </div>
        </div>
    </Teleport>
</template>
