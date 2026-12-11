<script setup>
import axios from 'axios';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { route } from 'ziggy-js';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

const open = ref(false);
const textarea = ref(null);
const draft = ref('');
const savedBody = ref('');
const version = ref(0);
const loaded = ref(false);
const loading = ref(false);
const saving = ref(false);
const conflict = ref(null);
const error = ref('');
const notice = ref('');
const dirty = computed(() => loaded.value && draft.value !== savedBody.value);
let request = null;

const headers = () => ({
    Accept: 'application/json',
    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
});

function applySaved(data) {
    draft.value = savedBody.value = data.body;
    version.value = data.version;
}

async function load() {
    const controller = new AbortController();
    request = controller;
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('personal_calendar.scratchpad.show'), {
            headers: headers(),
            signal: controller.signal,
        });
        if (controller.signal.aborted) return;
        applySaved(data);
        loaded.value = true;
    } catch {
        if (!controller.signal.aborted) error.value = '備忘録を読み込めませんでした。';
    } finally {
        if (request === controller) {
            request = null;
            loading.value = false;
        }
    }
    if (loaded.value && !controller.signal.aborted) {
        await nextTick();
        textarea.value?.focus();
    }
}

function setOpen(value) {
    if (open.value === value) return;
    if (!value) {
        if (saving.value || (dirty.value && !window.confirm('保存していない変更を破棄しますか？'))) return;
        request?.abort();
        open.value = false;
        return;
    }

    open.value = true;
    loaded.value = false;
    conflict.value = null;
    notice.value = '';
    load();
}

async function save() {
    if (!dirty.value || saving.value || conflict.value) return;
    const controller = new AbortController();
    request = controller;
    saving.value = true;
    error.value = '';
    notice.value = '';
    try {
        const { data } = await axios.put(route('personal_calendar.scratchpad.update'), {
            scratchpad_text: draft.value,
            version: version.value,
        }, { headers: headers(), signal: controller.signal });
        if (controller.signal.aborted) return;
        applySaved(data);
        notice.value = '保存しました。';
    } catch (err) {
        if (controller.signal.aborted) return;
        if (err.response?.status === 409) {
            conflict.value = err.response.data;
            return;
        }
        error.value = err.response?.data?.errors?.scratchpad_text?.[0] || '保存できませんでした。入力は残っています。';
    } finally {
        if (request === controller) {
            request = null;
            saving.value = false;
        }
    }
}

function resolveConflict(retainDraft) {
    const latest = conflict.value;
    if (retainDraft) {
        savedBody.value = latest.body;
        version.value = latest.version;
    } else {
        applySaved(latest);
    }
    conflict.value = null;
    textarea.value?.focus();
}

function beforeUnload(event) {
    if (!open.value || !dirty.value) return;
    event.preventDefault();
    event.returnValue = true;
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onUnmounted(() => {
    request?.abort();
    window.removeEventListener('beforeunload', beforeUnload);
});
</script>

<template>
    <Sheet :open="open" @update:open="setOpen">
        <SheetTrigger as-child>
            <button type="button" class="rounded border border-blue-300 px-3 py-1.5 text-sm text-blue-700 hover:bg-blue-50">
                備忘録
            </button>
        </SheetTrigger>
        <SheetContent class="w-full gap-0 overflow-y-auto bg-white sm:max-w-md">
            <SheetHeader class="pr-12">
                <SheetTitle>備忘録</SheetTitle>
                <SheetDescription class="sr-only">日付を指定しない本人用のメモ</SheetDescription>
            </SheetHeader>

            <p v-if="loading" role="status" class="px-4 text-sm text-gray-600">読み込み中…</p>
            <div v-else-if="!loaded" class="space-y-2 px-4 text-sm">
                <p v-if="error" role="alert" class="text-red-700">{{ error }}</p>
                <button type="button" class="text-blue-700 underline" @click="load">再読み込み</button>
            </div>
            <form v-else class="flex flex-1 flex-col gap-3 px-4 pb-4" @submit.prevent="save">
                <textarea ref="textarea" v-model="draft" aria-label="備忘録の内容" maxlength="10000" :disabled="saving"
                    class="min-h-48 flex-1 resize-y rounded-md border-gray-300 p-3 text-sm focus:border-blue-500 focus:ring-blue-500"
                    @input="notice = ''" />
                <div v-if="conflict" role="alert" class="space-y-2 rounded border border-amber-200 bg-amber-50 p-3 text-sm">
                    <p>別の画面で更新されています。最新の内容を確認してください。</p>
                    <div class="max-h-40 overflow-auto whitespace-pre-wrap break-words rounded bg-white p-2">{{ conflict.body || '（空欄）' }}</div>
                    <div class="flex flex-wrap gap-3">
                        <button type="button" class="text-blue-700 underline" @click="resolveConflict(false)">最新の内容を使う</button>
                        <button type="button" class="text-blue-700 underline" @click="resolveConflict(true)">下書きの編集を続ける</button>
                    </div>
                </div>
                <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
                <div class="flex items-center justify-end gap-3">
                    <p v-if="notice" role="status" class="text-sm text-green-700">{{ notice }}</p>
                    <button type="submit" :disabled="!dirty || saving || Boolean(conflict)"
                        class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                        {{ saving ? '保存中…' : '保存' }}
                    </button>
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
