<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    rows: { type: Object, default: null },
    q: { type: String, default: '' },
});

const word = ref(props.q);
const search = () => router.get(route('suna.sales.estimates.history'), word.value.trim() ? { q: word.value.trim() } : {}, { preserveState: true });
</script>

<template>
    <AppLayout title="過去の案件">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">過去の案件（参考資料）</h2>
        </template>

        <div class="rounded bg-white p-4 shadow sm:p-6">
            <p v-if="!rows" class="rounded bg-amber-50 p-3 text-sm text-amber-800">過去の実績データが、まだ登録されていません。</p>
            <template v-else>
                <form class="mb-3 flex gap-2" @submit.prevent="search">
                    <input v-model="word" type="search" placeholder="品名で検索" class="w-full max-w-xs rounded border-gray-300 text-sm" />
                    <button class="rounded bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">検索</button>
                </form>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-xs text-gray-500">
                                <th class="py-2 pr-3">見積日</th><th class="py-2 pr-3">品名</th><th class="py-2 pr-3">サイズ</th><th class="py-2 pr-3 text-right">部数</th><th class="py-2 pr-3">色数</th><th class="py-2">加工</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows.data" :key="r.id" class="border-b">
                                <td class="whitespace-nowrap py-2 pr-3 text-gray-500">{{ r.estimated_on }}</td>
                                <td class="py-2 pr-3">{{ r.title }}</td>
                                <td class="py-2 pr-3">{{ r.size_label }}</td>
                                <td class="py-2 pr-3 text-right">{{ r.copies?.toLocaleString() }}</td>
                                <td class="py-2 pr-3">{{ r.color_spec }}</td>
                                <td class="py-2 text-gray-600">{{ r.finishing_summary }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="!rows.data.length" class="py-6 text-center text-sm text-gray-400">該当する案件はありません。</p>
                <div class="mt-4 flex items-center justify-between text-sm text-gray-500">
                    <span>{{ rows.total.toLocaleString() }}件（{{ rows.current_page }} / {{ rows.last_page }}ページ）</span>
                    <span class="flex gap-3">
                        <Link v-if="rows.prev_page_url" :href="rows.prev_page_url" class="text-indigo-700 hover:underline">← 前へ</Link>
                        <Link v-if="rows.next_page_url" :href="rows.next_page_url" class="text-indigo-700 hover:underline">次へ →</Link>
                    </span>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
