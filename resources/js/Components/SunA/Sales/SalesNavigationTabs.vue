<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

// 営業エリア（AppLayout を使う画面）の共通タブ: ダッシュボード / カレンダー / 売上分析 / 見積（営業はリマインダー機能を使わない）。
// 売上分析は独立レイアウトの売上レポート（ReportShell）へ移る。営業の色: indigo。
// 出すのは、その人が使えるものだけ（売上分析の3つと、見積は、別々の許可）。
const props = defineProps({
    active: { type: String, default: '' },
});

const page = usePage();
const tabs = computed(() => [
    ...(page.props.auth?.salesReportAccess ? [
        { key: 'dashboard', label: 'ダッシュボード', href: route('suna.sales.dashboard') },
        { key: 'calendar', label: 'カレンダー', href: route('suna.sales.calendar') },
        { key: 'sales_analysis', label: '売上分析', href: route('suna.sales.report.index') },
    ] : []),
    ...(page.props.auth?.sunaEstimateAccess ? [{ key: 'estimates', label: '見積', href: route('suna.sales.estimates.index') }] : []),
]);

// 「見積」の中のメニュー。見積書は作りの違う画面なので、ふつうのリンクで別のタブに開く
const estimateMenu = computed(() => (props.active === 'estimates' ? [
    { component: 'SunA/Sales/Estimates/Index', label: '見積もり一覧', href: route('suna.sales.estimates.index') },
    { label: '見積もり作成', href: route('suna.sales.estimates.sheet'), newTab: true },
    { component: 'SunA/Sales/Estimates/History', label: '過去の案件', href: route('suna.sales.estimates.history') },
] : []));

const tab = (key) => [
    'rounded-md px-3 py-2 text-sm font-medium',
    props.active === key
        ? 'bg-indigo-100 text-indigo-700'
        : 'border border-indigo-200 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-800',
];
const childClass = (entry) => [
    'shrink-0 border-b-2 px-3 py-3 text-sm',
    page.component === entry.component ? 'border-indigo-600 font-semibold text-indigo-700' : 'border-transparent text-gray-600 hover:border-indigo-200 hover:text-indigo-700',
];
</script>

<template>
    <div class="mb-4">
        <nav class="flex flex-wrap gap-2" aria-label="Tabs">
            <Link v-for="item in tabs" :key="item.key" :href="item.href" :class="tab(item.key)">{{ item.label }}</Link>
        </nav>

        <nav v-if="estimateMenu.length" class="mt-3 flex gap-1 overflow-x-auto rounded bg-white px-3 shadow" aria-label="見積のメニュー">
            <template v-for="entry in estimateMenu" :key="entry.label">
                <a v-if="entry.newTab" :href="entry.href" target="_blank" rel="noopener" :class="childClass(entry)">{{ entry.label }}</a>
                <Link v-else :href="entry.href" :class="childClass(entry)">{{ entry.label }}</Link>
            </template>
        </nav>
    </div>
</template>
