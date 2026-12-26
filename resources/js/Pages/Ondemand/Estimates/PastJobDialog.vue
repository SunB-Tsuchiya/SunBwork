<script setup>
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import { yen } from '../format';

const emit = defineEmits(['close', 'use']);

const clients = ref([]);
const jobs = ref([]);
const client = ref(null);
const word = ref('');
const loading = ref(true);
const error = ref('');

const run = async (task) => {
    loading.value = true;
    error.value = '';
    try {
        await task();
    } catch {
        error.value = '読み込めませんでした。';
    }
    loading.value = false;
};

onMounted(() => run(async () => (clients.value = (await axios.get(route('ondemand.past.clients'))).data)));

const openClient = (c) =>
    run(async () => {
        jobs.value = (await axios.get(route('ondemand.past.jobs', { client: c.id }))).data;
        client.value = c;
        word.value = '';
    });

const useOrder = (job, order) =>
    run(async () => {
        const { data } = await axios.get(route('ondemand.past.draft', { client: client.value.id, job: job.id }), { params: { base: order.ref } });
        emit('use', data);
    });

const shownClients = computed(() => clients.value.filter((c) => c.name.includes(word.value.trim())));
const shownJobs = computed(() => jobs.value.filter((j) => j.name.includes(word.value.trim())).slice(0, 80));
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4" @click.self="emit('close')">
        <div class="flex max-h-[85vh] w-full max-w-3xl flex-col rounded bg-white p-4 shadow-lg">
            <div class="mb-2 flex items-center justify-between gap-3">
                <b>過去の仕事から作る</b>
                <button type="button" class="text-sm text-gray-500 underline" @click="emit('close')">閉じる</button>
            </div>
            <div class="mb-2 flex items-center gap-3">
                <button v-if="client" type="button" class="whitespace-nowrap text-sm text-cyan-700 underline" @click="client = null; word = ''">← 得意先を選び直す</button>
                <input v-model="word" type="search" :placeholder="client ? '品名でしぼる' : '得意先名でしぼる'" class="w-full rounded-md border-gray-300 text-sm" />
            </div>
            <p v-if="loading" class="text-sm text-gray-500">読み込み中…</p>
            <p v-if="error" class="text-sm text-red-600">{{ error }}</p>

            <div class="overflow-auto text-sm">
                <template v-if="!client">
                    <button v-for="c in shownClients" :key="c.id" type="button" class="flex w-full justify-between border-b px-2 py-2 text-left hover:bg-cyan-50" @click="openClient(c)">
                        <span>{{ c.name }}</span><span class="text-gray-500">{{ c.orders }}件</span>
                    </button>
                </template>
                <template v-else>
                    <details v-for="j in shownJobs" :key="j.id" class="border-b">
                        <summary class="cursor-pointer px-2 py-2 hover:bg-cyan-50">{{ j.name }}（{{ j.orders.length }}回）</summary>
                        <div v-for="o in j.orders" :key="o.ref" class="flex items-center justify-between gap-3 py-1 pl-6 pr-2">
                            <span>{{ o.date }} {{ o.slot }} {{ o.product }}</span>
                            <span class="flex items-center gap-3 whitespace-nowrap">
                                {{ yen(o.total) }}
                                <button type="button" class="rounded border border-cyan-700 px-2 py-0.5 text-xs text-cyan-700" :disabled="loading" @click="useOrder(j, o)">この回を使う</button>
                            </span>
                        </div>
                    </details>
                </template>
            </div>
        </div>
    </div>
</template>
