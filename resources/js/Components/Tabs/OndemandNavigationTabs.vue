<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Tabs">
        <!-- Ondemand カラー: cyan-700 -->
        <Link :href="route('ondemand.dashboard')" class="rounded-md bg-cyan-100 px-3 py-2 text-sm font-medium text-cyan-800">
            得意先と案件
        </Link>
    </nav>
</template>
