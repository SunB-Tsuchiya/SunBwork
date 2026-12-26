<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { num, yen } from '../format';
import SuggestInput from '../SuggestInput.vue';
import { searchKey } from '../search';

const props = defineProps({ clients: { type: Array, default: () => [] } });

const word = ref('');
const shown = computed(() => props.clients.filter((c) => searchKey(c.name).includes(searchKey(word.value))));
</script>

<template>
    <AppLayout title="Ondemand 得意先">
        <template #header><h2 class="text-xl font-semibold text-gray-800">得意先と案件</h2></template>

        <div class="rounded bg-white p-6 shadow">
            <p v-if="!clients.length" class="text-gray-600">過去の明細がまだ取り込まれていません。</p>
            <template v-else>
                <SuggestInput v-model="word" :options="clients.map((c) => c.name)" placeholder="得意先名でしぼる" class="mb-4 w-full max-w-sm" />
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-gray-600">
                                <th class="py-2 pr-4">得意先</th>
                                <th class="py-2 pr-4 text-right">受注</th>
                                <th class="py-2 pr-4 text-right">金額の合計</th>
                                <th class="py-2">最後の下版日</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in shown" :key="c.id" class="border-b hover:bg-cyan-50">
                                <td class="py-2 pr-4">
                                    <Link :href="route('ondemand.clients.show', { client: c.id })" class="text-cyan-700 underline">{{ c.name || '（名前なし）' }}</Link>
                                </td>
                                <td class="py-2 pr-4 text-right">{{ num(c.orders) }}</td>
                                <td class="py-2 pr-4 text-right">{{ yen(c.total) }}</td>
                                <td class="py-2">{{ c.last_date }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
