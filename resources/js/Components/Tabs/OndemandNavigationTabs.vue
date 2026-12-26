<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const current = computed(() => (page.component === 'Ondemand/Dashboard' ? 'dashboard' : 'past'));

// Ondemand カラー: cyan-700。見積書は作りの違う画面なので、ふつうのリンクで別のタブに開く
const tab = (key) => [
    'rounded-md px-3 py-2 text-sm font-medium',
    current.value === key ? 'bg-cyan-100 text-cyan-800' : 'border border-cyan-700 text-cyan-700 hover:bg-cyan-50',
];
</script>

<template>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Tabs">
        <Link :href="route('ondemand.dashboard')" :class="tab('dashboard')">ダッシュボード</Link>
        <a :href="route('ondemand.sheet')" target="_blank" rel="noopener" :class="tab('sheet')">見積もり</a>
        <a :href="route('ondemand.sheet', { list: 1 })" target="_blank" rel="noopener" :class="tab('list')">保存一覧・精算</a>
        <Link :href="route('ondemand.clients.index')" :class="tab('past')">過去の案件（参考資料）</Link>
    </nav>
</template>
