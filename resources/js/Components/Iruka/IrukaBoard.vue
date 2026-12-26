<template>
    <div class="mx-auto max-w-2xl rounded-lg border border-gray-200 bg-white shadow-sm overflow-hidden">

        <header v-if="isSunbrain" class="border-b border-blue-100 bg-blue-50 px-4 py-3">
            <h2 class="text-base font-semibold text-gray-900">在籍ボード</h2>
            <p class="mt-2 text-sm font-medium text-gray-800">こまめな更新をお願いします</p>
            <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-gray-700">
                <li>外出の際は、予定戻り時間の記入をお願いします。</li>
                <li>1時間以上離席する際は、「離席」に変更ください。その際、予定戻り時間の記入もお願いします。</li>
                <li>外出NRの場合は、翌日の予定も記入をお願いします。</li>
            </ul>
            <dl class="mt-3 flex flex-wrap gap-x-5 gap-y-1 border-t border-blue-100 pt-2 text-sm">
                <div v-for="{ name, number } in officePhones" :key="name" class="flex items-baseline">
                    <dt class="font-medium text-gray-700">{{ name }}：</dt>
                    <dd><a :href="`tel:${number}`" class="text-blue-700 hover:underline">{{ number }}</a></dd>
                </div>
            </dl>
            <!-- 外部公開URLの案内文（サンエー印刷の営業へ送る用） -->
            <div class="mt-2 border-t border-blue-100 pt-2">
                <div class="flex items-center justify-between gap-3">
                    <span id="iruka-share-label" class="text-sm font-medium text-gray-700">サンエー印刷営業と在籍ボードを共有したい場合</span>
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="showShare"
                        aria-labelledby="iruka-share-label"
                        :class="['relative inline-flex h-6 w-11 flex-shrink-0 items-center rounded-full transition-colors', showShare ? 'bg-blue-600' : 'bg-gray-300']"
                        @click="showShare = !showShare"
                    >
                        <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform', showShare ? 'translate-x-5' : 'translate-x-0.5']" />
                    </button>
                </div>
                <div v-if="showShare" class="mt-2">
                    <pre class="whitespace-pre-wrap break-words rounded border border-gray-200 bg-white p-3 font-sans text-sm text-gray-800">{{ shareText }}</pre>
                    <button type="button" class="mt-2 rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700" @click="copyShareText">
                        {{ shareCopied ? 'コピーしました' : '文面をコピー' }}
                    </button>
                </div>
            </div>
        </header>

        <!-- 部署タブ（複数部署のときのみ表示） -->
        <div v-if="deptTabs.length > 1" class="flex border-b border-gray-200 bg-gray-50 overflow-x-auto">
            <button
                v-for="dept in deptTabs"
                :key="dept.id"
                type="button"
                class="shrink-0 px-4 py-2.5 text-sm font-medium border-b-2 transition-colors whitespace-nowrap"
                :class="activeDept === dept.id
                    ? 'border-blue-500 text-blue-600 bg-white'
                    : 'border-transparent text-gray-500 hover:text-gray-700'"
                @click="activeDept = dept.id"
            >{{ dept.name }}</button>
        </div>

        <div class="divide-y divide-gray-100">
            <!-- 出社中グループ -->
            <template v-if="presentUsers.length > 0">
                <div class="flex items-center justify-between bg-green-50 px-4 py-1.5">
                    <span class="text-xs font-medium text-green-600">出社中 {{ presentUsers.length }}人</span>
                    <span class="text-xs font-medium text-green-600 w-12 text-right shrink-0">最終更新</span>
                </div>
                <div
                    v-for="u in presentUsers"
                    :key="u.id"
                    class="flex items-center gap-2 px-4 py-1.5 cursor-pointer hover:bg-blue-50 transition-colors"
                    @click="openModal(u)"
                >
                    <span class="w-28 shrink-0 font-bold text-cyan-700 text-sm truncate">{{ u.name }}</span>
                    <span
                        v-if="u.comment"
                        class="flex-1 min-w-0 rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600 whitespace-pre-line"
                    >{{ u.comment }}</span>
                    <div v-else class="flex-1" />
                    <div class="flex items-center gap-1 shrink-0">
                        <span class="h-2 w-2 rounded-full shrink-0" :class="resolveStatusDisplay(u.status).dot" />
                        <span class="text-sm font-medium" :class="resolveStatusDisplay(u.status).textColor">
                            {{ resolveStatusDisplay(u.status).label }}<span v-if="u.status_source==='absence_plan'" class="ml-1 text-[10px]">（予定）</span>
                        </span>
                    </div>
                    <span class="text-xs text-black/80 w-12 text-right shrink-0">{{ formatTime(u.updated_at) }}</span>
                </div>
            </template>

            <!-- 退社・休暇グループ -->
            <template v-if="absentUsers.length > 0">
                <div class="bg-gray-50 px-4 py-1.5" :class="{ 'border-t border-gray-200': presentUsers.length > 0 }">
                    <span class="text-xs font-medium text-gray-400">退社・休暇 {{ absentUsers.length }}人</span>
                </div>
                <div
                    v-for="u in absentUsers"
                    :key="u.id"
                    class="flex items-center gap-2 px-4 py-1.5 cursor-pointer hover:bg-gray-50 transition-colors opacity-50"
                    @click="openModal(u)"
                >
                    <span class="w-28 shrink-0 font-bold text-gray-500 text-sm truncate">{{ u.name }}</span>
                    <span
                        v-if="u.comment"
                        class="flex-1 min-w-0 rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-500 whitespace-pre-line"
                    >{{ u.comment }}</span>
                    <div v-else class="flex-1" />
                    <div class="flex items-center gap-1 shrink-0">
                        <span class="h-2 w-2 rounded-full shrink-0" :class="resolveStatusDisplay(u.status).dot" />
                        <span class="text-sm font-medium" :class="resolveStatusDisplay(u.status).textColor">
                            {{ resolveStatusDisplay(u.status).label }}<span v-if="u.status_source==='absence_plan'" class="ml-1 text-[10px]">（予定）</span>
                        </span>
                    </div>
                    <span class="text-xs text-black/80 w-12 text-right shrink-0">{{ formatTime(u.updated_at) }}</span>
                </div>
            </template>

            <!-- メンバーなし -->
            <div v-if="filteredUsers.length === 0" class="py-8 text-center text-sm text-gray-400">
                表示するメンバーがいません
            </div>
        </div>

        <!-- ステータス更新モーダル -->
        <IrukaStatusModal
            v-if="modalTarget"
            :show="showModal"
            :target-user="modalTarget"
            :is-self="modalTarget.id === authUser?.id"
            :statuses="statuses"
            @close="showModal = false"
            @save="handleSave"
            @clear="handleClear"
        />
    </div>
</template>

<script setup>
import { usePage } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted, onUnmounted, inject } from 'vue';
import IrukaStatusModal from './IrukaStatusModal.vue';
import { getStatus, resolveStatus } from './statusConfig.js';

const props = defineProps({
    departments:   { type: Array,  default: () => [] },
    defaultDeptId: { type: Number, default: null },
    // 開くたびに defaultDeptId のタブにする(部署ごとのダッシュボード用)
    pinned:        { type: Boolean, default: false },
});

const page = usePage();
const isSunbrain = computed(() => page.props.auth?.companyType === 'sunbrain');
const officePhones = [
    { name: '組版', number: '03-3823-3164' },
    { name: '製版', number: '03-3927-7279' },
    { name: '総務', number: '03-3823-3161' },
];

// 外部公開URLの案内文（コピーしてそのまま送れる形）
const showShare = ref(false);
const shareCopied = ref(false);
const shareText = computed(() => {
    const url = route().has('external.presence.index') ? route('external.presence.index') : '';
    return [
        'お疲れさまです。',
        'サン・ブレーンの在籍ボードは、下記のURLから確認できます。',
        '',
        url,
        '',
        '・suna.co.jp のメールアドレスをお持ちの方のみご利用いただけます。',
        '・メールアドレスを入力すると、6桁の認証コードがメールで届きます（有効期限10分）。',
        '・認証コードのメールは、迷惑メールに入ることがあります。',
        '・3分ほど経っても何も届かない場合は、サン・ブレーンの土屋までご連絡ください。',
        '・認証は初回のみです。同じブラウザであれば、次回からはそのまま見られます。',
    ].join('\n');
});
async function copyShareText() {
    try {
        await navigator.clipboard.writeText(shareText.value);
        shareCopied.value = true;
        setTimeout(() => { shareCopied.value = false; }, 2000);
    } catch (_) {
        window.alert('コピーできませんでした。文面を選択してコピーしてください。');
    }
}

const authUser = inject('authUser', null);
const users    = ref([]);
const statuses = ref(null);

// 退社・休暇グループに分類するスラッグ
const ABSENT_SLUGS = new Set(['left', 'paid_leave', 'special_leave', 'early_leave']);

// 部署タブ（「全部署」なし、各部署のみ）
const deptTabs = computed(() => props.departments);

// localStorage から復元。無効値は defaultDeptId → 最初の部署の順でフォールバック
const DEPT_KEY = 'iruka_active_dept';
function initDept() {
    const saved = props.pinned ? null : localStorage.getItem(DEPT_KEY);
    if (saved && saved !== 'null') {
        const n = Number(saved);
        if (props.departments.some(d => d.id === n)) return n;
    }
    if (props.defaultDeptId && props.departments.some(d => d.id === props.defaultDeptId)) {
        return props.defaultDeptId;
    }
    return props.departments[0]?.id ?? null;
}
const activeDept = ref(initDept());

watch(activeDept, (val) => {
    if (!props.pinned) localStorage.setItem(DEPT_KEY, val === null ? 'null' : String(val));
});

const showModal   = ref(false);
const modalTarget = ref(null);
let pollTimer = null;

// statusMap: slug → resolveStatus(orderRecord) のマップ（カスタム対応）
const statusMap = computed(() => {
    if (!statuses.value) return null;
    const map = {};
    statuses.value.forEach(s => { map[s.slug] = resolveStatus(s); });
    return map;
});

function resolveStatusDisplay(slug) {
    return statusMap.value?.[slug] ?? getStatus(slug);
}

const filteredUsers = computed(() => {
    if (!activeDept.value) return users.value;
    return users.value.filter(u => u.department_id === activeDept.value || !u.department_id);
});

const presentUsers = computed(() => filteredUsers.value.filter(u => !ABSENT_SLUGS.has(u.status)));
const absentUsers  = computed(() => filteredUsers.value.filter(u =>  ABSENT_SLUGS.has(u.status)));

onMounted(async () => {
    await Promise.all([fetchPresence(), fetchStatuses()]);
    pollTimer = setInterval(fetchPresence, 60000);
    window.addEventListener('iruka:refresh', fetchPresence);
});

onUnmounted(() => {
    clearInterval(pollTimer);
    window.removeEventListener('iruka:refresh', fetchPresence);
});

async function fetchPresence() {
    try {
        const res  = await window.axios.get('/presence');
        users.value = res.data;
    } catch (_) {}
}

async function fetchStatuses() {
    try {
        const res      = await window.axios.get('/presence/statuses');
        statuses.value = res.data;
    } catch (_) {}
}

function openModal(u) {
    modalTarget.value = { ...u };
    showModal.value   = true;
}

async function handleSave({ userId, status, comment }) {
    showModal.value = false; // 先に閉じる（iOS Safari 対策）
    try {
        await window.axios.post(`/presence/${userId}`, { status, comment });
        await fetchPresence();
        window.dispatchEvent(new CustomEvent('iruka:refresh'));
    } catch (_) {}
}

async function handleClear() {
    showModal.value = false; // 先に閉じる（iOS Safari 対策）
    try {
        await window.axios.post('/presence/self/clear');
        await fetchPresence();
        window.dispatchEvent(new CustomEvent('iruka:refresh'));
    } catch (_) {}
}

function formatTime(dt) {
    if (!dt) return '未更新';
    const d   = new Date(dt);
    const now = new Date();
    const hh  = String(d.getHours()).padStart(2, '0');
    const mi  = String(d.getMinutes()).padStart(2, '0');

    const isToday = d.getFullYear() === now.getFullYear()
        && d.getMonth() === now.getMonth()
        && d.getDate() === now.getDate();
    if (isToday) return `${hh}:${mi}`;

    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${mm}/${dd} ${hh}:${mi}`;
}
</script>
