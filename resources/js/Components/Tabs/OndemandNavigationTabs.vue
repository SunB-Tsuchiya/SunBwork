<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const current = computed(() => {
    const c = page.component;
    if (c === 'Ondemand/Estimates/Index') return 'list';
    return c.startsWith('Ondemand/Estimates/') ? 'sheet' : 'past';
});

// Ondemand カラー: cyan-700
const tab = (key) => [
    'rounded-md px-3 py-2 text-sm font-medium',
    current.value === key ? 'bg-cyan-100 text-cyan-800' : 'border border-cyan-700 text-cyan-700 hover:bg-cyan-50',
];
</script>

<template>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Tabs">
        <Link :href="route('ondemand.dashboard')" :class="tab('sheet')">見積書</Link>
        <Link :href="route('ondemand.estimates.index')" :class="tab('list')">保存一覧</Link>
        <Link :href="route('ondemand.clients.index')" :class="tab('past')">過去の案件（参考資料）</Link>
    </nav>
</template>
