<script setup>
import { computed, ref } from 'vue';
import { searchKey } from './search';

// 全角・半角などを区別せずに候補を出す入力欄
const props = defineProps({
    modelValue: { type: String, default: '' },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const active = ref(-1);
const shown = computed(() => {
    const word = searchKey(props.modelValue);
    const hit = word ? props.options.filter((o) => searchKey(o).includes(word)) : props.options;
    return hit.slice(0, 10);
});

function choose(value) {
    emit('update:modelValue', value);
    open.value = false;
}
function type(e) {
    emit('update:modelValue', e.target.value);
    open.value = true;
    active.value = -1;
}
function key(e) {
    if (e.isComposing) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        open.value = true;
        const n = shown.value.length;
        active.value = n ? (active.value + (e.key === 'ArrowDown' ? 1 : n - 1) + n) % n : -1;
    } else if (e.key === 'Enter' && open.value && shown.value[active.value] !== undefined) {
        choose(shown.value[active.value]);
    } else if (e.key === 'Escape') {
        open.value = false;
    }
}
</script>

<template>
    <div class="relative">
        <input
            :value="modelValue" :placeholder="placeholder" type="search" autocomplete="off"
            class="w-full rounded-md border-gray-300 text-sm"
            @input="type" @keydown="key" @focus="open = true" @blur="open = false"
        />
        <ul v-if="open && shown.length" class="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-md border border-gray-200 bg-white text-sm shadow-lg">
            <li
                v-for="(option, i) in shown" :key="option"
                class="cursor-pointer px-3 py-1.5" :class="i === active ? 'bg-cyan-100' : 'hover:bg-cyan-50'"
                @mousedown.prevent="choose(option)"
            >{{ option }}</li>
        </ul>
    </div>
</template>
