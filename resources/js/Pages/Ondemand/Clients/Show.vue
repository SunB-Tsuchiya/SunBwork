<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { num, yen } from '../format';

const props = defineProps({
    client: { type: Object, required: true },
    jobs: { type: Array, default: () => [] },
});

const word = ref('');
const repeatedOnly = ref(true);
const limit = ref(100);

const years = computed(() => [...new Set(props.jobs.flatMap((j) => Object.keys(j.years)))].sort());
const filtered = computed(() =>
    props.jobs.filter((j) => (!repeatedOnly.value || j.count > 1) && j.name.includes(word.value.trim())),
);
watch([word, repeatedOnly], () => (limit.value = 100));
</script>

<template>
    <AppLayout title="Ondemand 案件">
        <template #header><h2 class="text-xl font-semibold text-gray-800">{{ client.name }} の案件</h2></template>

        <div class="rounded bg-white p-6 shadow">
            <Link :href="route('ondemand.clients.index')" class="text-sm text-cyan-700 underline">← 得意先の一覧</Link>
            <div class="my-4 flex flex-wrap items-center gap-4">
                <input v-model="word" type="search" placeholder="品名でしぼる" class="w-full max-w-sm rounded-md border-gray-300 text-sm" />
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="repeatedOnly" type="checkbox" class="rounded border-gray-300" />
                    2回以上ある案件だけ
                </label>
                <span class="text-sm text-gray-500">{{ num(filtered.length) }}件</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left text-gray-600">
                            <th class="py-2 pr-4">案件（直近の品名）</th>
                            <th class="py-2 pr-4 text-right">回数</th>
                            <th v-for="y in years" :key="y" class="whitespace-nowrap py-2 pr-4 text-right">{{ y }}年</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="j in filtered.slice(0, limit)" :key="j.id" class="border-b align-top hover:bg-cyan-50">
                            <td class="min-w-[16rem] py-2 pr-4">
                                <Link :href="route('ondemand.jobs.show', { client: client.id, job: j.id })" class="text-cyan-700 underline">{{ j.name || '（品名なし）' }}</Link>
                            </td>
                            <td class="py-2 pr-4 text-right">{{ j.count }}</td>
                            <td v-for="y in years" :key="y" class="whitespace-nowrap py-2 pr-4 text-right">
                                <template v-if="j.years[y]">
                                    {{ yen(j.years[y].total) }}
                                    <div class="text-xs text-gray-500">{{ j.years[y].count }}回</div>
                                </template>
                                <span v-else class="text-gray-300">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button v-if="filtered.length > limit" type="button" class="mt-4 rounded-md border border-cyan-700 px-4 py-2 text-sm text-cyan-700" @click="limit += 100">
                さらに表示
            </button>
        </div>
    </AppLayout>
</template>
