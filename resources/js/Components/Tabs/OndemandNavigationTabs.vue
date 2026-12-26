<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

// Ondemand カラー: cyan-700。上段はまとまり、下段はその中のメニュー(進行管理の画面と同じ形)
const page = usePage();
const current = computed(() => {
    if (page.component === 'Ondemand/Dashboard') return 'dashboard';
    return page.component.startsWith('Ondemand/Settlements/') ? 'settlements' : 'past';
});

const topTabs = computed(() => [
    { key: 'dashboard', label: 'ダッシュボード', href: route('ondemand.dashboard') },
    { key: 'estimates', label: '見積・精算', href: route('ondemand.settlements.index') },
]);
const activeTop = computed(() => (current.value === 'dashboard' ? 'dashboard' : 'estimates'));

// 見積もりは作りの違う画面なので、ふつうのリンクで別のタブに開く
const children = computed(() => [
    { key: 'sheet', label: '見積もり', href: route('ondemand.sheet'), newTab: true },
    { key: 'settlements', label: '精算一覧', href: route('ondemand.settlements.index') },
    { key: 'past', label: '過去の案件（参考資料）', href: route('ondemand.clients.index') },
]);

const topClass = (key) => [
    'rounded-md px-3 py-2 text-sm font-medium',
    activeTop.value === key ? 'bg-cyan-100 text-cyan-800' : 'border border-cyan-200 text-cyan-700 hover:bg-cyan-50 hover:text-cyan-900',
];
const childClass = (key) => [
    'shrink-0 border-b-2 px-3 py-3 text-sm',
    current.value === key ? 'border-cyan-700 font-semibold text-cyan-800' : 'border-transparent text-gray-600 hover:border-cyan-200 hover:text-cyan-800',
];

function onMobileSelect(event) {
    if (event.target.value) router.get(event.target.value);
}
</script>

<template>
    <div class="mb-4">
        <div class="sm:hidden">
            <select
                :value="topTabs.find((item) => item.key === activeTop)?.href"
                class="w-full rounded-md border border-cyan-300 bg-white px-3 py-2 text-sm text-cyan-800 shadow-sm"
                aria-label="オンデマンドのメニュー" @change="onMobileSelect"
            >
                <option v-for="item in topTabs" :key="item.key" :value="item.href">{{ item.label }}</option>
            </select>
        </div>

        <nav class="hidden flex-wrap gap-2 sm:flex" aria-label="オンデマンドのメニュー">
            <Link v-for="item in topTabs" :key="item.key" :href="item.href" :class="topClass(item.key)">{{ item.label }}</Link>
        </nav>

        <nav v-if="activeTop === 'estimates'" class="mt-3 flex gap-1 overflow-x-auto rounded bg-white px-3 shadow" aria-label="見積・精算のメニュー">
            <template v-for="entry in children" :key="entry.key">
                <a v-if="entry.newTab" :href="entry.href" target="_blank" rel="noopener" :class="childClass(entry.key)">{{ entry.label }}</a>
                <Link v-else :href="entry.href" :class="childClass(entry.key)">{{ entry.label }}</Link>
            </template>
        </nav>
    </div>
</template>
