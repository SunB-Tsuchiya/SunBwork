<script setup>
// 見積(サンエー印刷)。画面は見積アプリのHTMLを枠の中に表示する(画面全体の指定が、SunBwork側とぶつからないようにする)。
import AppLayout from '@/layouts/AppLayout.vue';
</script>

<template>
    <AppLayout title="見積（移植中）" :fluid="true">
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">見積（移植中）</h2>
        </template>

        <div class="rounded bg-white p-2 shadow">
            <p class="mb-2 text-sm text-gray-600">
                移植の途中です。保存・似た仕事から作る・用紙の値上げは、まだ使えません。単価は過去の実績からの近似値です。
                <a :href="route('superadmin.estimates.sheet')" target="_blank" rel="noopener" class="ml-2 text-blue-700 underline">別の画面で開く</a>
            </p>
            <iframe :src="route('superadmin.estimates.sheet')" title="見積書" class="h-[80vh] w-full border border-gray-200"></iframe>
        </div>
    </AppLayout>
</template>
