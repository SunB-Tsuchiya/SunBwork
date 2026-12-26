<script setup>
// 見積(サンエー印刷)の移植準備ページ。中身は仮で、移植した機能から順に置き換える。
import AppLayout from '@/layouts/AppLayout.vue';

const groups = [
    { label: 'PHPへ移植する', items: ['行の金額の計算', '台数・通し・連数の計算', '単価の引き当てと根拠', '用紙の値上げの反映', '似た仕事の検索', '見積の保存'] },
    { label: '画面', items: ['見積書の形の入力画面', '会話で入力', '印刷・PDF'] },
    { label: 'PCでの作業のまま', items: ['Excelの読み取り', '分析と精度の検証', 'ローカルLLM(将来)'] },
];
</script>

<template>
    <AppLayout title="見積(移植準備)">
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">見積(移植準備)</h2>
        </template>

        <div class="rounded bg-white p-6 shadow">
            <p class="text-sm text-gray-600">仮のページです。実績のデータは、まだ入っていません。</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <section v-for="group in groups" :key="group.label" class="rounded border border-gray-200 p-4">
                    <h3 class="font-semibold text-gray-800">{{ group.label }}</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">
                        <li v-for="item in group.items" :key="item">{{ item }}</li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
