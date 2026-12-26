<script setup>
import { Link } from '@inertiajs/vue3';
// Ondemand カラー: cyan-700。見積書は別の作りの画面なので、ふつうのリンクで開く
</script>

<template>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Tabs">
        <a :href="route('ondemand.sheet')" class="rounded-md border border-cyan-700 px-3 py-2 text-sm font-medium text-cyan-700 hover:bg-cyan-50">見積書</a>
        <Link :href="route('ondemand.clients.index')" class="rounded-md bg-cyan-100 px-3 py-2 text-sm font-medium text-cyan-800">過去の案件（参考資料）</Link>
    </nav>
</template>
