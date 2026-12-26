<script setup>
import DateInput from '@/Components/Prepress/DateInput.vue';
import { PrepressPdfError, preparePrepressUpload } from '@/composables/preparePrepressUpload';
import AppLayout from '@/layouts/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';
import SuggestInput from '../SuggestInput.vue';

const props = defineProps({
    ticket: { type: Object, default: null },
    prefill: { type: Object, default: () => ({}) },
    statuses: { type: Object, default: () => ({}) },
    clients: { type: Array, default: () => [] },
    salesReps: { type: Array, default: () => [] },
});

const source = props.ticket ?? props.prefill;
const form = useForm({
    jobcode: source.jobcode ?? '',
    client_name: source.client_name ?? '',
    title: source.title ?? '',
    sales_rep: source.sales_rep ?? '',
    sales_rep_id: source.sales_rep_id ?? null,
    submission_date: source.submission_date ?? '',
    delivery_date: source.delivery_date ?? '',
    status: source.status && source.status !== 'deleted' ? source.status : 'scheduled',
    memo: source.memo ?? '',
    sheet_code: source.sheet_code ?? null,
    image: null,
    keep_image: true,
});
const repNames = computed(() => props.salesReps.map((r) => r.name));
const converting = ref(false);

async function submit() {
    if (converting.value || form.processing) return;
    const file = form.image;
    let image = null;
    converting.value = true;
    try {
        image = file ? await preparePrepressUpload(file) : null;
    } catch (error) {
        form.setError('image', error instanceof PrepressPdfError ? error.message : '添付ファイルを読み込めませんでした。');
        return;
    } finally {
        converting.value = false;
    }
    const url = props.ticket ? route('ondemand.tickets.update', { ticket: props.ticket.id }) : route('ondemand.tickets.store');
    form.transform((data) => ({
        ...data,
        image,
        sales_rep_id: props.salesReps.find((r) => r.name === data.sales_rep)?.id ?? null,
    })).post(url, { forceFormData: true });
}
</script>

<template>
    <AppLayout :title="ticket ? '伝票の編集' : '伝票登録'">
        <template #header>
            <h2 class="text-xl font-semibold text-gray-800">{{ ticket ? '伝票の編集' : '伝票登録' }}</h2>
        </template>

        <form class="mx-auto max-w-2xl space-y-4 rounded-lg bg-white p-6 shadow" @submit.prevent="submit">
            <p v-if="form.sheet_code && !ticket" class="rounded bg-cyan-50 px-3 py-2 text-sm text-cyan-800">保存した見積から読み込みました。</p>
            <label class="block text-sm font-semibold text-gray-700">伝票番号
                <input v-model="form.jobcode" maxlength="100" class="mt-1 w-full rounded-md border-gray-300 text-sm font-normal" />
                <span v-if="form.errors.jobcode" class="text-xs text-red-600">{{ form.errors.jobcode }}</span>
            </label>
            <div>
                <p class="mb-1 text-sm font-semibold text-gray-700">クライアント</p>
                <SuggestInput v-model="form.client_name" :options="clients" placeholder="過去の明細のクライアントから候補が出ます" />
            </div>
            <label class="block text-sm font-semibold text-gray-700">案件名 <span class="text-red-500">*</span>
                <input v-model="form.title" required maxlength="255" class="mt-1 w-full rounded-md border-gray-300 text-sm font-normal" />
                <span v-if="form.errors.title" class="text-xs text-red-600">{{ form.errors.title }}</span>
            </label>
            <div>
                <p class="mb-1 text-sm font-semibold text-gray-700">担当営業</p>
                <SuggestInput v-model="form.sales_rep" :options="repNames" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="mb-1 text-sm font-semibold text-gray-700">入稿日</p>
                    <DateInput v-model="form.submission_date" />
                    <span v-if="form.errors.submission_date" class="text-xs text-red-600">{{ form.errors.submission_date }}</span>
                </div>
                <div>
                    <p class="mb-1 text-sm font-semibold text-gray-700">納品日</p>
                    <DateInput v-model="form.delivery_date" />
                    <span v-if="form.errors.delivery_date" class="text-xs text-red-600">{{ form.errors.delivery_date }}</span>
                </div>
            </div>
            <label class="block text-sm font-semibold text-gray-700">状態
                <select v-model="form.status" class="mt-1 w-full rounded-md border-gray-300 text-sm font-normal">
                    <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <label class="block text-sm font-semibold text-gray-700">備考
                <textarea v-model="form.memo" rows="4" class="mt-1 w-full rounded-md border-gray-300 text-sm font-normal" />
            </label>
            <div>
                <p class="mb-1 text-sm font-semibold text-gray-700">伝票画像（画像・PDF）</p>
                <input type="file" accept="image/*,.pdf" class="text-sm" @change="form.image = $event.target.files?.[0] ?? null" />
                <div v-if="ticket?.image_url && !form.image" class="mt-2">
                    <img v-if="form.keep_image" :src="ticket.image_url" alt="伝票画像" class="max-h-60 rounded border" />
                    <label class="mt-1 flex items-center gap-1 text-xs text-gray-600">
                        <input type="checkbox" :checked="!form.keep_image" class="rounded border-gray-300" @change="form.keep_image = !$event.target.checked" />今の画像を外す
                    </label>
                </div>
                <span v-if="form.errors.image" class="text-xs text-red-600">{{ form.errors.image }}</span>
            </div>
            <div class="flex items-center justify-between">
                <Link :href="route('ondemand.board')" class="text-sm text-gray-500 hover:text-gray-700">← ボードに戻る</Link>
                <button type="submit" :disabled="converting || form.processing" class="rounded-lg bg-cyan-700 px-6 py-2 text-sm font-semibold text-white hover:bg-cyan-800 disabled:opacity-50">{{ ticket ? '更新' : '登録' }}</button>
            </div>
        </form>
    </AppLayout>
</template>
