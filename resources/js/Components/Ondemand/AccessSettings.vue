<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';

const props = defineProps({
    enabled: { type: Boolean, default: false },
    users: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
    // 全体の ON/OFF(オンデマンドだけ)、保存先、表の見出し
    hasMaster: { type: Boolean, default: true },
    saveRoute: { type: String, default: 'ondemand.access.save' },
    columnLabel: { type: String, default: '見る' },
    countLabel: { type: String, default: '見られる人' },
});

const EMPLOYMENT_LABELS = { regular: '正社員', contract: '契約社員', dispatch: '派遣社員', outsource: '業務委託' };

// SuperAdmin の「権限管理 → オンデマンド表示設定」の中身。
// 申請者管理のメンバー設定と同じ形: スイッチを動かして、まとめて「保存する」
const local = ref(props.users.map((u) => ({ ...u })));
const saved = ref(new Map(props.users.map((u) => [u.id, u.enabled])));
const shown = ref(props.enabled);
const savedShown = ref(props.enabled);
const selectedDept = ref(null);
const fullOnly = ref(false);
const hasFull = computed(() => local.value.some((u) => u.full_role));
const selectedEmployment = ref(null);
const saving = ref(false);
const justSaved = ref(false);
const errorMessage = ref('');

const employmentOptions = computed(() => {
    const present = new Set(local.value.map((u) => u.employment_type));
    return [
        { key: 'staff', label: '正社員・契約社員', types: ['regular', 'contract'] },
        ...['dispatch', 'outsource'].filter((t) => present.has(t)).map((t) => ({ key: t, label: EMPLOYMENT_LABELS[t], types: [t] })),
    ];
});
const visibleUsers = computed(() => {
    const opt = employmentOptions.value.find((o) => o.key === selectedEmployment.value);
    return local.value.filter((u) =>
        (selectedDept.value === null || u.department_id === selectedDept.value)
        && (!opt || opt.types.includes(u.employment_type))
        && (!fullOnly.value || u.full_role));
});
const enabledCount = computed(() => local.value.filter((u) => u.enabled).length);
const changedCount = computed(() => local.value.filter((u) => saved.value.get(u.id) !== u.enabled).length);
const dirty = computed(() => changedCount.value > 0 || shown.value !== savedShown.value);

const toggle = (u) => { u.enabled = !u.enabled; justSaved.value = false; };
const setVisible = (value) => { visibleUsers.value.forEach((u) => { u.enabled = value; }); justSaved.value = false; };
function cancel() {
    local.value.forEach((u) => { u.enabled = saved.value.get(u.id); });
    shown.value = savedShown.value;
}

async function save() {
    saving.value = true;
    errorMessage.value = '';
    try {
        await axios.put(route(props.saveRoute), {
            enabled: shown.value,
            items: local.value.map((u) => ({ user_id: u.id, enabled: u.enabled })),
        });
        saved.value = new Map(local.value.map((u) => [u.id, u.enabled]));
        savedShown.value = shown.value;
        justSaved.value = true;
    } catch {
        errorMessage.value = '保存できませんでした。ページを読み込み直してください。';
    } finally {
        saving.value = false;
    }
}

const warnUnload = (e) => { if (dirty.value) e.preventDefault(); };
onMounted(() => addEventListener('beforeunload', warnUnload));
onBeforeUnmount(() => removeEventListener('beforeunload', warnUnload));

const chip = (active) => ['rounded-full px-3 py-1 text-xs font-medium transition-colors', active ? 'bg-cyan-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'];
</script>

<template>
        <div class="rounded bg-white px-4 py-6 shadow sm:p-6">
            <slot name="note">
                <p class="text-sm text-gray-500">
                    「表示する」を ON にすると、オンデマンド部署と Admin の人が使えます。下の表で ON にした人は、Admin・Clerk なら<strong>すべての操作</strong>ができ、ほかの人は<strong>見るだけ</strong>です（スケジュールボードと見積・精算。金額も見えます）。<br>
                    OFF の間は、SuperAdmin と、下の表で ON にした人だけが使えます（できることは同じです）。オンデマンド部署には表示されません。変更したら、「保存する」を押してください。
                </p>
            </slot>

            <div v-if="hasMaster" class="mt-4 flex items-center gap-3 rounded border border-cyan-200 bg-cyan-50 px-4 py-3">
                <button type="button" role="switch" :aria-checked="shown" class="relative h-5 w-9 shrink-0 rounded-full transition-colors" :class="shown ? 'bg-cyan-600' : 'bg-gray-300'" @click="shown = !shown; justSaved = false">
                    <span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white transition-transform" :class="shown ? 'translate-x-4' : ''" />
                </button>
                <span class="text-sm font-semibold text-gray-800">オンデマンドを表示する（{{ shown ? 'ON' : 'OFF' }}）</span>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" :class="chip(selectedDept === null)" @click="selectedDept = null">すべての部署</button>
                <button v-for="d in departments" :key="d.id" type="button" :class="chip(selectedDept === d.id)" @click="selectedDept = d.id">{{ d.name }}</button>
            </div>
            <div class="mt-2 flex flex-wrap gap-2">
                <button type="button" :class="chip(selectedEmployment === null)" @click="selectedEmployment = null">すべての区分</button>
                <button v-for="o in employmentOptions" :key="o.key" type="button" :class="chip(selectedEmployment === o.key)" @click="selectedEmployment = o.key">{{ o.label }}</button>
                <button v-if="hasFull" type="button" :class="chip(fullOnly)" :aria-pressed="fullOnly" @click="fullOnly = !fullOnly">Admin・Clerkだけ</button>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500">
                <span>{{ countLabel }}: <strong class="text-gray-800">{{ enabledCount }}</strong> / {{ local.length }}人（表示中: {{ visibleUsers.length }}人）</span>
                <span class="flex gap-2">
                    <button type="button" class="rounded border border-gray-300 px-2 py-1 text-gray-600 hover:bg-gray-50" @click="setVisible(true)">表示中をすべて ON</button>
                    <button type="button" class="rounded border border-gray-300 px-2 py-1 text-gray-600 hover:bg-gray-50" @click="setVisible(false)">表示中をすべて OFF</button>
                </span>
            </div>

            <table class="mt-2 w-full text-sm">
                <thead>
                    <tr class="border-b text-left text-xs text-gray-500">
                        <th class="py-1.5 pr-3">名前</th><th class="py-1.5 pr-3">部署</th><th class="py-1.5 pr-3">役職</th><th class="py-1.5 pr-3">区分</th><th class="py-1.5 text-right">{{ columnLabel }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in visibleUsers" :key="u.id" class="border-b" :class="u.enabled ? '' : 'bg-gray-50'">
                        <td class="py-1.5 pr-3" :class="u.enabled ? 'text-gray-800' : 'text-gray-500'">{{ u.name }}<span v-if="u.full_role" class="ml-2 rounded bg-indigo-100 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-800">{{ u.full_role }}</span></td>
                        <td class="py-1.5 pr-3 text-xs text-gray-500">{{ u.department_name ?? '―' }}</td>
                        <td class="py-1.5 pr-3 text-xs text-gray-500">{{ u.position_title ?? '―' }}</td>
                        <td class="py-1.5 pr-3 text-xs text-gray-500">{{ EMPLOYMENT_LABELS[u.employment_type] ?? u.employment_type }}</td>
                        <td class="py-1.5 text-right">
                            <button type="button" role="switch" :aria-checked="u.enabled" class="relative inline-block h-5 w-9 rounded-full align-middle transition-colors" :class="u.enabled ? 'bg-cyan-600' : 'bg-gray-300'" @click="toggle(u)">
                                <span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white transition-transform" :class="u.enabled ? 'translate-x-4' : ''" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <span class="text-sm">
                    <span v-if="errorMessage" class="text-red-600">{{ errorMessage }}</span>
                    <span v-else-if="dirty" class="text-amber-700">未保存の変更があります（{{ changedCount }}人）</span>
                    <span v-else-if="justSaved" class="text-cyan-800">✓ 保存しました</span>
                </span>
                <span class="flex gap-2">
                    <button type="button" class="rounded border border-gray-300 px-4 py-2 text-sm text-gray-600 disabled:opacity-50" :disabled="!dirty || saving" @click="cancel">キャンセル</button>
                    <button type="button" class="rounded bg-cyan-700 px-5 py-2 text-sm font-semibold text-white hover:bg-cyan-800 disabled:opacity-50" :disabled="!dirty || saving" @click="save">{{ saving ? '保存中…' : '保存する' }}</button>
                </span>
            </div>
        </div>
</template>
