<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import IrukaBoard from '@/Components/Iruka/IrukaBoard.vue';
import { usePage } from '@inertiajs/vue3';

defineProps({
    departments: { type: Array, default: () => [] },
    boardDepartmentId: { type: Number, default: null },
});

const user = usePage().props.user;
</script>

<template>
    <AppLayout title="Ondemand Dashboard" :user="user">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">【オンデマンド】{{ user?.name || 'ユーザー' }}さんのページ</h2>
        </template>

        <div class="space-y-4">
            <!-- イルカ在席ボード -->
            <IrukaBoard :departments="departments" :default-dept-id="boardDepartmentId" pinned />
        </div>
    </AppLayout>
</template>
