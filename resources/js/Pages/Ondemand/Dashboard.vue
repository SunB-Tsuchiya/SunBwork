<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import IrukaBoard from '@/Components/Iruka/IrukaBoard.vue';
import { Link, usePage } from '@inertiajs/vue3';

defineProps({
    departments: { type: Array, default: () => [] },
    userDepartmentId: { type: Number, default: null },
});

const user = usePage().props.user;
</script>

<template>
    <AppLayout title="Ondemand Dashboard" :user="user">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">【オンデマンド】{{ user?.name || 'ユーザー' }}さんのページ</h2>
        </template>

        <div class="space-y-4">
            <!-- 見積書と保存一覧は、見積書だけの画面を別のタブで開く -->
            <div class="flex flex-wrap gap-3">
                <a :href="route('ondemand.sheet')" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg bg-cyan-700 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-800">
                    📝 見積もり
                </a>
                <a :href="route('ondemand.sheet', { list: 1 })" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg bg-cyan-600 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-700">
                    📄 保存一覧・精算
                </a>
                <Link :href="route('ondemand.clients.index')" class="inline-flex items-center gap-2 rounded-lg bg-cyan-500 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-600">
                    📚 過去の案件
                </Link>
            </div>

            <!-- イルカ在席ボード -->
            <IrukaBoard :departments="departments" :default-dept-id="userDepartmentId" />
        </div>
    </AppLayout>
</template>
