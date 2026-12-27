<script setup>
import AccessSettings from '@/Components/Ondemand/AccessSettings.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps({
    enabled: { type: Boolean, default: false },
    users: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
});
</script>

<template>
    <AppLayout title="オンデマンド表示設定">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">オンデマンド表示設定</h2>
        </template>

        <AccessSettings :enabled="enabled" :users="users" :departments="departments" />
    </AppLayout>
</template>
