<script setup>
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
    active: { type: String, default: '' },
});

const page = usePage();
const canAccessWeeklySchedule = computed(() => Boolean(page.props.auth?.canAccessWeeklySchedule));
const isDiaryManager = computed(() => page.props.auth?.isDiaryManager ?? false);
const canAccessSalesAnalysis = computed(() => page.props.auth?.canAccessSalesAnalysis ?? false);

// 一般会社（サンエー印刷等）は総務/経理ごとに許可リストで絞る。サン・ブレーンは従来どおり全タブ
const isGeneral = computed(() => page.props.auth?.companyType === 'general');
// 総務/経理は現在同じタブ構成（今後それぞれ機能追加予定）
const generalAllowed = ['dashboard', 'announcements', 'calendar', 'reminders', 'applications', 'employees'];
const showTab = (key) => !isGeneral.value || generalAllowed.includes(key);

// Clerk カラー: purple
const isKeiri = computed(() => isGeneral.value && page.props.auth?.clerkKind === 'keiri');
// 「申請」タブは全 Clerk に表示（交通費は両社共通。年末調整などの種類は、ハブでサンエー印刷の総務にだけ出す）
const showApplications = computed(() => true);
// 「社員情報」タブ: サンエー印刷の総務で、社員情報を見る権限がある人（管理者は常に可）
const showEmployees = computed(() => isGeneral.value && Boolean(page.props.auth?.staffAccess?.viewEmployees));
const tab = (key) => [
    'rounded-md px-3 py-2 text-sm font-medium',
    props.active === key
        ? (isKeiri.value ? 'bg-teal-100 text-teal-700' : 'bg-purple-100 text-purple-700')
        : (isKeiri.value
            ? 'border border-teal-200 text-teal-600 hover:bg-teal-50 hover:text-teal-800'
            : 'border border-purple-200 text-purple-600 hover:bg-purple-50 hover:text-purple-800'),
];

function tryRoute(name) {
    try { return route(name); } catch { return null; }
}

const tabs = computed(() => [
    { key: 'dashboard', href: tryRoute('clerk.dashboard'), label: 'ダッシュボード' },
    { key: 'announcements', href: tryRoute('clerk.announcements.index'), label: 'お知らせ通知' },
    { key: 'calendar', href: tryRoute('clerk.calendar'), label: 'カレンダー' },
    { key: 'reminders', href: tryRoute('clerk.reminders.index'), label: 'リマインダー設定' },
    { key: 'applications', href: tryRoute('clerk.applications.index'), label: '申請', condition: showApplications.value },
    { key: 'employees', href: tryRoute('clerk.general_affairs.employees.index'), label: '社員情報', condition: showEmployees.value },
    { key: 'diaries', href: tryRoute('diary_manager.diaryinteractions.index'), label: '日報管理', condition: isDiaryManager.value },
    {
        key: 'sales_analysis',
        href: tryRoute('clerk.sales_analysis.dashboard'),
        label: '売上分析',
        condition: canAccessSalesAnalysis.value && typeof route === 'function' && route().has('clerk.sales_analysis.dashboard'),
    },
    { key: 'weekly_schedule', href: tryRoute('clerk.weekly_schedule.index'), label: '週間スケジュール', condition: canAccessWeeklySchedule.value },
].filter(t => t.condition !== false && t.href && showTab(t.key)));

function onMobileSelect(e) {
    const href = e.target.value;
    if (href) router.get(href);
}
</script>

<template>
    <div class="mb-4">
        <!-- モバイル: ドロップダウン -->
        <div class="sm:hidden">
            <select
                @change="onMobileSelect"
                :class="isKeiri ? 'border-teal-300 text-teal-700 focus:border-teal-500 focus:ring-teal-500' : 'border-purple-300 text-purple-700 focus:border-purple-500 focus:ring-purple-500'" class="w-full rounded-md border bg-white px-3 py-2 text-sm shadow-sm focus:outline-none focus:ring-1"
            >
                <option value="">— ページを選択 —</option>
                <option
                    v-for="t in tabs"
                    :key="t.key"
                    :value="t.href"
                    :selected="active === t.key"
                >{{ t.label }}</option>
            </select>
        </div>

        <!-- デスクトップ: タブ -->
        <nav class="hidden sm:flex flex-wrap gap-2" aria-label="Tabs">
            <Link v-if="showTab('dashboard')" :href="route('clerk.dashboard')" :class="tab('dashboard')">
                ダッシュボード
            </Link>
            <Link v-if="showTab('announcements')" :href="route('clerk.announcements.index')" :class="tab('announcements')">
                お知らせ通知
            </Link>
            <Link v-if="showTab('calendar')" :href="route('clerk.calendar')" :class="tab('calendar')">
                カレンダー
            </Link>
            <Link v-if="showTab('reminders')" :href="route('clerk.reminders.index')" :class="tab('reminders')">
                リマインダー設定
            </Link>
            <Link
                v-if="showApplications"
                :href="route('clerk.applications.index')"
                :class="tab('applications')"
            >
                申請
            </Link>
            <Link
                v-if="showEmployees"
                :href="route('clerk.general_affairs.employees.index')"
                :class="tab('employees')"
            >
                社員情報
            </Link>
            <Link
                v-if="showTab('diaries') && isDiaryManager"
                :href="route('diary_manager.diaryinteractions.index')"
                :class="tab('diaries')"
            >
                日報管理
            </Link>
            <Link
                v-if="showTab('sales_analysis') && canAccessSalesAnalysis && typeof route === 'function' && route().has('clerk.sales_analysis.dashboard')"
                :href="route('clerk.sales_analysis.dashboard')"
                :class="tab('sales_analysis')"
            >
                売上分析
            </Link>
            <Link
                v-if="canAccessWeeklySchedule && typeof route === 'function' && route().has('clerk.weekly_schedule.index')"
                :href="route('clerk.weekly_schedule.index')"
                :class="tab('weekly_schedule')"
            >
                週間スケジュール
            </Link>
        </nav>
    </div>
</template>
