<script setup>
import { ref, onBeforeUnmount } from 'vue';

// 入力欄＋候補表示（案件／クライアント／営業）。候補に無い文字列もそのまま入力できる
const props = defineProps({
    modelValue: { type: String, default: '' },
    kind: { type: String, required: true }, // item | client | sales
    teamId: { type: Number, required: true },
    routePrefix: { type: String, required: true },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'select', 'commit']);

const items = ref([]);
const open = ref(false);
let timer = null;
let seq = 0;

async function fetchItems(q) {
    const my = ++seq;
    try {
        const { data } = await window.axios.get(
            route(`${props.routePrefix}.weekly_schedule.suggest`, { kind: props.kind, q, team_id: props.teamId }),
        );
        if (my !== seq) return; // 古い応答は捨てる
        items.value = data.items ?? [];
        open.value = items.value.length > 0;
    } catch {
        items.value = [];
        open.value = false;
    }
}

function onInput(e) {
    emit('update:modelValue', e.target.value);
    clearTimeout(timer);
    const q = e.target.value.trim();
    // 品目・クライアントは1文字から、営業は空でも候補を出す
    if (q === '' && props.kind !== 'sales') {
        open.value = false;
        return;
    }
    timer = setTimeout(() => fetchItems(q), 250);
}

function onFocus(e) {
    if (props.kind === 'sales') fetchItems(e.target.value.trim());
}

function pick(item) {
    open.value = false;
    emit('select', item);
}

function onBlur() {
    // 候補のクリック（mousedown）を先に処理させるため、少し遅らせて閉じる
    setTimeout(() => {
        open.value = false;
        emit('commit');
    }, 150);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="relative">
        <input
            :value="modelValue"
            type="text"
            class="w-full rounded border border-gray-300 px-1.5 py-1 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 disabled:bg-gray-100"
            :disabled="disabled"
            autocomplete="off"
            @input="onInput"
            @focus="onFocus"
            @blur="onBlur"
            @keydown.esc="open = false"
        />
        <ul v-if="open" class="absolute left-0 z-30 mt-0.5 max-h-60 min-w-full overflow-auto rounded border border-gray-300 bg-white text-sm shadow-lg">
            <li
                v-for="(it, i) in items"
                :key="i"
                class="cursor-pointer whitespace-nowrap px-2 py-1 hover:bg-indigo-50"
                @mousedown.prevent="pick(it)"
            >
                {{ it.label }}
                <span v-if="it.sub" class="ml-2 text-xs text-gray-500">{{ it.sub }}</span>
            </li>
        </ul>
    </div>
</template>
