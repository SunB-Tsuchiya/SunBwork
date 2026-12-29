<script setup>
import { ORDER_CHANNELS, orderChannelLabel, useOrderChannel } from '@/Composables/useOrderChannel';

// 売上分析の全画面に共通の「合計／サンエー印刷経由／独自受注」の切り替え。SalesAnalysisShell が分析画面に出す。
const { orderChannel, setOrderChannel } = useOrderChannel();

// 色は経路の配色（青=経由、橙=独自）に合わせる
const activeClass = { all: 'bg-indigo-600 text-white', standard: 'bg-blue-600 text-white', direct: 'bg-orange-500 text-white' };
const noteClass = { standard: 'text-blue-700', direct: 'text-orange-700' };
</script>

<template>
    <div class="mb-3 flex flex-wrap items-center gap-3">
        <span class="text-xs font-medium text-gray-500">表示する売上</span>
        <div class="flex overflow-hidden rounded-md border border-gray-300 bg-white text-sm" role="group" aria-label="表示する売上">
            <button
                v-for="c in ORDER_CHANNELS"
                :key="c.value"
                type="button"
                class="px-3 py-1.5"
                :class="orderChannel === c.value ? `${activeClass[c.value]} font-semibold` : 'text-gray-600 hover:bg-gray-50'"
                :aria-pressed="orderChannel === c.value"
                @click="setOrderChannel(c.value)"
            >{{ c.label }}</button>
        </div>
        <span v-if="orderChannel !== 'all'" class="text-xs font-semibold" :class="noteClass[orderChannel]">{{ orderChannelLabel(orderChannel) }}だけの数字を表示しています（前年比・ランキング・Excel出力も同じ）</span>
    </div>
</template>
