<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    ready: { type: Boolean, default: false },
});

const word = ref('');
const shown = computed(() => props.rows.filter((r) => `${r.client} ${r.title}`.includes(word.value.trim())));

async function remove(row) {
    if (!confirm('この保存した見積を削除しますか？元に戻せません。')) return;
    await axios.post(route('suna.sales.estimates.saved.delete'), { id: row.id });
    router.reload();
}
</script>

<template>
    <AppLayout title="見積もり一覧">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">見積もり一覧</h2>
        </template>

        <div class="rounded bg-white p-4 shadow sm:p-6">
            <p v-if="!ready" class="mb-3 rounded bg-amber-50 p-3 text-sm text-amber-800">単価の実績データが、まだ登録されていません。登録されると、見積もりを作れます。</p>
            <input v-model="word" type="search" placeholder="得意先・品名で絞り込み" class="mb-3 w-full max-w-xs rounded border-gray-300 text-sm" />
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left text-xs text-gray-500">
                            <th class="py-2 pr-3">保存日時</th><th class="py-2 pr-3">得意先</th><th class="py-2 pr-3">品名</th><th class="py-2 pr-3 text-right">部数</th><th class="py-2 pr-3 text-right">合計（税抜）</th><th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in shown" :key="r.id" class="border-b hover:bg-indigo-50/40">
                            <td class="whitespace-nowrap py-2 pr-3 text-gray-500">{{ r.saved_at }}</td>
                            <td class="py-2 pr-3">{{ r.client }}</td>
                            <td class="py-2 pr-3">{{ r.title }}</td>
                            <td class="py-2 pr-3 text-right">{{ r.copies }}</td>
                            <td class="py-2 pr-3 text-right">{{ r.total }}</td>
                            <td class="whitespace-nowrap py-2 text-right">
                                <a :href="route('suna.sales.estimates.sheet', { open: r.id })" target="_blank" rel="noopener" class="mr-3 text-indigo-700 hover:underline">開く</a>
                                <button type="button" class="text-red-600 hover:underline" @click="remove(r)">削除</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="!shown.length" class="py-6 text-center text-sm text-gray-400">保存した見積はありません。</p>
        </div>
    </AppLayout>
</template>
