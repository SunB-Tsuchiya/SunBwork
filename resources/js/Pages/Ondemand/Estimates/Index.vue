<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { yen } from '../format';

const props = defineProps({ estimates: { type: Array, default: () => [] } });

const word = ref('');
const shown = computed(() =>
    props.estimates.filter((e) => `${e.client_name ?? ''} ${e.product_name ?? ''}`.includes(word.value.trim())),
);
const remove = (e) => {
    if (confirm('この見積を削除します。元に戻せません。よいですか？')) {
        router.delete(route('ondemand.estimates.destroy', e.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Ondemand 保存一覧">
        <template #header><h2 class="text-xl font-semibold text-gray-800">保存した見積</h2></template>

        <div class="rounded bg-white p-6 shadow">
            <input v-model="word" type="search" placeholder="得意先・品名でしぼる" class="mb-4 w-full max-w-sm rounded-md border-gray-300 text-sm" />
            <p v-if="!shown.length" class="text-gray-600">保存した見積はありません。</p>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left text-gray-600">
                            <th class="py-2 pr-4">日付</th>
                            <th class="py-2 pr-4">得意先</th>
                            <th class="py-2 pr-4">品名</th>
                            <th class="py-2 pr-4">担当</th>
                            <th class="py-2 pr-4 text-right">税込価格</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in shown" :key="e.id" class="border-b hover:bg-cyan-50">
                            <td class="whitespace-nowrap py-2 pr-4">{{ e.estimate_date }}</td>
                            <td class="py-2 pr-4">{{ e.client_name }}</td>
                            <td class="py-2 pr-4">
                                <Link :href="route('ondemand.estimates.edit', e.id)" class="text-cyan-700 underline">{{ e.product_name || '（品名なし）' }}</Link>
                            </td>
                            <td class="py-2 pr-4">{{ e.person }}</td>
                            <td class="whitespace-nowrap py-2 pr-4 text-right">{{ yen(e.total + e.tax) }}</td>
                            <td class="py-2"><button type="button" class="text-red-600 underline" @click="remove(e)">削除</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
