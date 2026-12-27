<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

// Ondemand カラー: cyan-700。上段はまとまり、下段はその中のメニュー(進行管理の画面と同じ形)
const page = usePage();
const canManage = computed(() => page.props.auth?.user?.ondemandAccess === 'manage');
// 閲覧だけの人には出さないメニュー
const MANAGE_ONLY = ['sheet', 'past', 'master', 'import', 'tickets', 'sales_reps'];
const current = computed(() => {
    if (page.component === 'Ondemand/Dashboard') return 'dashboard';
    if (page.component === 'Ondemand/Board') return 'board';
    if (page.component.startsWith('Ondemand/Access/')) return 'access';
    if (page.component.startsWith('Ondemand/Estimates/')) return 'estimate_list';
    if (page.component.startsWith('Ondemand/Tickets/')) return 'tickets';
    if (page.component.startsWith('Ondemand/Yearly/')) return 'yearly';
    if (page.component.startsWith('Ondemand/Prices/')) return 'master';
    if (page.component.startsWith('Ondemand/Imports/')) return 'import';
    if (page.component.startsWith('Ondemand/SalesReps/')) return 'sales_reps';
    return page.component.startsWith('Ondemand/Settlements/') ? 'settlements' : 'past';
});

const topTabs = computed(() => [
    { key: 'dashboard', label: 'ダッシュボード', href: route('ondemand.dashboard') },
    { key: 'estimates', label: '見積・精算', href: route('ondemand.estimates.index') },
    { key: 'schedule', label: 'スケジュール', href: route('ondemand.board') },
]);
const activeTop = computed(() => {
    if (current.value === 'dashboard' || current.value === 'access') return current.value;
    return ['board', 'yearly', 'tickets', 'sales_reps'].includes(current.value) ? 'schedule' : 'estimates';
});

// 見積もりは作りの違う画面なので、ふつうのリンクで別のタブに開く
const entries = computed(() => (activeTop.value === 'schedule' ? [
    { key: 'board', label: 'スケジュールボード', href: route('ondemand.board') },
    { key: 'yearly', label: '年間予定', href: route('ondemand.yearly.index') },
    { key: 'tickets', label: '伝票一覧', href: route('ondemand.tickets.index') },
    { key: 'sales_reps', label: '営業担当管理', href: route('ondemand.sales_reps.index') },
] : [
    { key: 'estimate_list', label: '見積もり一覧', href: route('ondemand.estimates.index') },
    { key: 'sheet', label: '見積もり作成', href: route('ondemand.sheet'), newTab: true },
    { key: 'settlements', label: '精算一覧', href: route('ondemand.settlements.index') },
    { key: 'past', label: '過去の案件', href: route('ondemand.clients.index') },
    { key: 'master', label: '単価マスター', href: route('ondemand.master.index') },
    { key: 'import', label: 'データ取り込み', href: route('ondemand.import.index') },
]));
const children = computed(() => entries.value.filter((entry) => canManage.value || !MANAGE_ONLY.includes(entry.key)));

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

        <nav v-if="['estimates', 'schedule'].includes(activeTop)" class="mt-3 flex gap-1 overflow-x-auto rounded bg-white px-3 shadow" :aria-label="`${topTabs.find((item) => item.key === activeTop)?.label}のメニュー`">
            <template v-for="entry in children" :key="entry.key">
                <a v-if="entry.newTab" :href="entry.href" target="_blank" rel="noopener" :class="childClass(entry.key)">{{ entry.label }}</a>
                <Link v-else :href="entry.href" :class="childClass(entry.key)">{{ entry.label }}</Link>
            </template>
        </nav>
    </div>
</template>
