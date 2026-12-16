<script setup>
// 在籍ボード 外部公開ページ（サン・ブレーン・読み取り専用）
// 社内ログイン外の画面のため AppLayout は使わない独立レイアウト（設計: z_instructions/EXTBOARD_PLAN1.md）
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { getStatus, resolveStatus } from '@/Components/Iruka/statusConfig.js';

const props = defineProps({
    authenticated: { type: Boolean, default: false },
    email: { type: String, default: null },
    departments: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
});

// ---------------------------------------------------------------
// 共通: CSRF は meta tag から取得する（さくらでは XSRF-TOKEN クッキーが発行されないため）
// ---------------------------------------------------------------
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function postJson(url, body = {}) {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
    let data = {};
    try { data = await res.json(); } catch (_) { /* 本文なし */ }
    return { ok: res.ok, status: res.status, data };
}

// ---------------------------------------------------------------
// 認証（メール → 6桁コード）
// ---------------------------------------------------------------
const step = ref('email'); // 'email' | 'code'
const emailInput = ref('');
const codeInput = ref('');
const busy = ref(false);
const errorMessage = ref('');
const infoMessage = ref('');
const resendWait = ref(0);
let resendTimer = null;

function startResendWait() {
    resendWait.value = 30;
    clearInterval(resendTimer);
    resendTimer = setInterval(() => {
        resendWait.value -= 1;
        if (resendWait.value <= 0) clearInterval(resendTimer);
    }, 1000);
}

function describeFailure(r, fallback) {
    if (r.status === 429) return '操作が多すぎます。しばらく待ってからお試しください。';
    if (r.status === 419) return 'ページの有効期限が切れました。再読み込みしてからお試しください。';
    if (r.status === 422 && r.data?.errors?.email) return 'メールアドレスの形式が正しくありません。';
    return r.data?.message || fallback;
}

async function sendCode() {
    if (busy.value || !emailInput.value) return;
    busy.value = true;
    errorMessage.value = '';
    infoMessage.value = '';
    try {
        const r = await postJson(route('external.presence.code'), { email: emailInput.value.trim() });
        if (!r.ok) {
            errorMessage.value = describeFailure(r, '送信に失敗しました。時間をおいて再度お試しください。');
            return;
        }
        // 管理者が登録済みのアドレスは、コードなしでそのまま入れる
        if (r.data?.authenticated) {
            router.visit(route('external.presence.index'), { replace: true });
            return;
        }
        step.value = 'code';
        codeInput.value = '';
        infoMessage.value = '入力したメールアドレス宛に認証コードを送信しました。';
        startResendWait();
    } catch (_) {
        errorMessage.value = '通信に失敗しました。接続を確認してください。';
    } finally {
        busy.value = false;
    }
}

async function verifyCode() {
    if (busy.value || codeInput.value.length !== 6) return;
    busy.value = true;
    errorMessage.value = '';
    try {
        const r = await postJson(route('external.presence.verify'), {
            email: emailInput.value.trim(),
            code: codeInput.value.trim(),
        });
        if (!r.ok) {
            errorMessage.value = describeFailure(r, 'コードが正しくないか、期限が切れています。');
            return;
        }
        // 認証済み画面へ（クッキーが保存されるので、次回以降は認証不要）
        router.visit(route('external.presence.index'), { replace: true });
    } catch (_) {
        errorMessage.value = '通信に失敗しました。接続を確認してください。';
    } finally {
        busy.value = false;
    }
}

function backToEmail() {
    step.value = 'email';
    errorMessage.value = '';
    infoMessage.value = '';
}

async function forgetDevice() {
    if (!window.confirm('この端末の記憶を解除します。次回はメール認証が必要です。よろしいですか？')) return;
    try {
        await postJson(route('external.presence.logout'));
    } catch (_) { /* 失敗しても画面は初期化する */ }
    router.visit(route('external.presence.index'), { replace: true });
}

// ---------------------------------------------------------------
// ボード表示
// ---------------------------------------------------------------
const users = ref([]);
const loaded = ref(false);
let pollTimer = null;

// 退社・休暇グループに分類するスラッグ（社内ボードと同じ）
const ABSENT_SLUGS = new Set(['left', 'paid_leave', 'special_leave', 'early_leave']);

const statusMap = computed(() => {
    const map = {};
    props.statuses.forEach((s) => { map[s.slug] = resolveStatus(s); });
    return map;
});
const statusOf = (slug) => statusMap.value[slug] ?? getStatus(slug);

const DEPT_KEY = 'ext_board_active_dept';
function initDept() {
    const saved = Number(localStorage.getItem(DEPT_KEY));
    if (saved && props.departments.some((d) => d.id === saved)) return saved;
    return props.departments[0]?.id ?? null;
}
const activeDept = ref(initDept());
watch(activeDept, (v) => localStorage.setItem(DEPT_KEY, String(v ?? '')));

const filteredUsers = computed(() => {
    if (!activeDept.value) return users.value;
    return users.value.filter((u) => u.department_id === activeDept.value || !u.department_id);
});
const presentUsers = computed(() => filteredUsers.value.filter((u) => !ABSENT_SLUGS.has(u.status)));
const absentUsers = computed(() => filteredUsers.value.filter((u) => ABSENT_SLUGS.has(u.status)));

async function fetchBoard() {
    try {
        const res = await fetch(route('external.presence.data'), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.status === 401) {
            // 記憶が失効した → 認証画面に戻す
            router.visit(route('external.presence.index'), { replace: true });
            return;
        }
        if (res.ok) {
            users.value = await res.json();
            loaded.value = true;
        }
    } catch (_) { /* 次回のポーリングで再試行 */ }
}

function formatTime(dt) {
    if (!dt) return '未更新';
    const d = new Date(dt.replace(' ', 'T'));
    const now = new Date();
    const hh = String(d.getHours()).padStart(2, '0');
    const mi = String(d.getMinutes()).padStart(2, '0');
    const isToday = d.getFullYear() === now.getFullYear()
        && d.getMonth() === now.getMonth()
        && d.getDate() === now.getDate();
    if (isToday) return `${hh}:${mi}`;
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${mm}/${dd} ${hh}:${mi}`;
}

onMounted(() => {
    if (!props.authenticated) return;
    fetchBoard();
    pollTimer = setInterval(fetchBoard, 60000);
});
onUnmounted(() => {
    clearInterval(pollTimer);
    clearInterval(resendTimer);
});
</script>

<template>
    <Head title="在籍ボード">
        <!-- 検索エンジンに載せない -->
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="min-h-screen bg-gray-100 px-3 py-6 sm:px-6">
        <div class="mx-auto max-w-2xl">

            <!-- ============ 認証画面 ============ -->
            <div v-if="!authenticated" class="mx-auto max-w-sm rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                <h1 class="text-lg font-semibold text-gray-900">在籍ボード</h1>
                <p class="mt-1 text-sm text-gray-600">サン・ブレーンの在籍状況を確認できます。</p>

                <!-- ステップ1: メールアドレス -->
                <form v-if="step === 'email'" class="mt-5 space-y-3" @submit.prevent="sendCode">
                    <label class="block text-sm font-medium text-gray-700" for="ext-email">メールアドレス</label>
                    <input
                        id="ext-email"
                        v-model="emailInput"
                        type="email"
                        inputmode="email"
                        autocomplete="email"
                        required
                        class="block w-full rounded border border-gray-300 px-3 py-2 text-base focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                    />
                    <p class="text-xs text-gray-500">
                        例：<span class="font-mono">yamada@suna.co.jp</span><br />
                        会社のメールアドレス（suna.co.jp）宛に、6桁の認証コードをお送りします。
                    </p>
                    <p v-if="errorMessage" class="text-sm text-red-600" role="alert">{{ errorMessage }}</p>
                    <button
                        type="submit"
                        :disabled="busy || !emailInput"
                        class="w-full rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                    >{{ busy ? '送信中…' : '認証コードを送る' }}</button>
                </form>

                <!-- ステップ2: 6桁コード -->
                <form v-else class="mt-5 space-y-3" @submit.prevent="verifyCode">
                    <p v-if="infoMessage" class="rounded bg-blue-50 px-3 py-2 text-sm text-blue-800">{{ infoMessage }}</p>
                    <p class="text-sm text-gray-700">
                        <span class="font-mono">{{ emailInput }}</span> に届いた6桁のコードを入力してください。
                    </p>
                    <label class="block text-sm font-medium text-gray-700" for="ext-code">認証コード</label>
                    <input
                        id="ext-code"
                        v-model="codeInput"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        required
                        class="block w-full rounded border border-gray-300 px-3 py-2 text-center font-mono text-xl tracking-[0.5em] focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
                        @input="codeInput = codeInput.replace(/\D/g, '').slice(0, 6)"
                    />
                    <p class="text-xs text-gray-500">
                        例：<span class="font-mono">123456</span>（10分間有効）。届かない場合は迷惑メールフォルダもご確認ください。
                    </p>
                    <p v-if="errorMessage" class="text-sm text-red-600" role="alert">{{ errorMessage }}</p>
                    <button
                        type="submit"
                        :disabled="busy || codeInput.length !== 6"
                        class="w-full rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                    >{{ busy ? '確認中…' : '確認する' }}</button>
                    <div class="flex items-center justify-between text-sm">
                        <button type="button" class="text-gray-600 underline" @click="backToEmail">メールアドレスを変更</button>
                        <button
                            type="button"
                            :disabled="busy || resendWait > 0"
                            class="text-blue-700 underline disabled:text-gray-400 disabled:no-underline"
                            @click="sendCode"
                        >{{ resendWait > 0 ? `再送（${resendWait}秒後）` : 'コードを再送する' }}</button>
                    </div>
                </form>

                <p class="mt-5 border-t border-gray-100 pt-3 text-xs text-gray-500">
                    一度認証すると、このブラウザでは次回から認証なしで開けます。
                </p>
            </div>

            <!-- ============ ボード ============ -->
            <div v-else class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <header class="flex items-start justify-between gap-3 border-b border-blue-100 bg-blue-50 px-4 py-3">
                    <div>
                        <h1 class="text-base font-semibold text-gray-900">在籍ボード（サン・ブレーン）</h1>
                        <p class="mt-0.5 text-xs text-gray-500">閲覧専用 / 60秒ごとに自動更新</p>
                    </div>
                    <button type="button" class="shrink-0 text-xs text-gray-500 underline" @click="forgetDevice">この端末の記憶を解除</button>
                </header>

                <!-- 部署タブ（複数部署のときのみ表示） -->
                <div v-if="departments.length > 1" class="flex overflow-x-auto border-b border-gray-200 bg-gray-50">
                    <button
                        v-for="dept in departments"
                        :key="dept.id"
                        type="button"
                        class="shrink-0 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition-colors"
                        :class="activeDept === dept.id
                            ? 'border-blue-500 bg-white text-blue-600'
                            : 'border-transparent text-gray-500 hover:text-gray-700'"
                        @click="activeDept = dept.id"
                    >{{ dept.name }}</button>
                </div>

                <div class="divide-y divide-gray-100">
                    <!-- 出社中グループ -->
                    <template v-if="presentUsers.length > 0">
                        <div class="flex items-center justify-between bg-green-50 px-4 py-1.5">
                            <span class="text-xs font-medium text-green-600">出社中 {{ presentUsers.length }}人</span>
                            <span class="w-12 shrink-0 text-right text-xs font-medium text-green-600">最終更新</span>
                        </div>
                        <div v-for="u in presentUsers" :key="u.id" class="flex items-center gap-2 px-4 py-1.5">
                            <span class="w-28 shrink-0 truncate text-sm font-bold text-cyan-700">{{ u.name }}</span>
                            <span
                                v-if="u.comment"
                                class="min-w-0 flex-1 whitespace-pre-line break-words rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600"
                            >{{ u.comment }}</span>
                            <div v-else class="flex-1" />
                            <div class="flex shrink-0 items-center gap-1">
                                <span class="h-2 w-2 shrink-0 rounded-full" :class="statusOf(u.status).dot" />
                                <span class="text-sm font-medium" :class="statusOf(u.status).textColor">{{ statusOf(u.status).label }}</span>
                            </div>
                            <span class="w-12 shrink-0 text-right text-xs text-black/80">{{ formatTime(u.updated_at) }}</span>
                        </div>
                    </template>

                    <!-- 退社・休暇グループ -->
                    <template v-if="absentUsers.length > 0">
                        <div class="bg-gray-50 px-4 py-1.5" :class="{ 'border-t border-gray-200': presentUsers.length > 0 }">
                            <span class="text-xs font-medium text-gray-400">退社・休暇 {{ absentUsers.length }}人</span>
                        </div>
                        <div v-for="u in absentUsers" :key="u.id" class="flex items-center gap-2 px-4 py-1.5 opacity-50">
                            <span class="w-28 shrink-0 truncate text-sm font-bold text-gray-500">{{ u.name }}</span>
                            <span
                                v-if="u.comment"
                                class="min-w-0 flex-1 whitespace-pre-line break-words rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-500"
                            >{{ u.comment }}</span>
                            <div v-else class="flex-1" />
                            <div class="flex shrink-0 items-center gap-1">
                                <span class="h-2 w-2 shrink-0 rounded-full" :class="statusOf(u.status).dot" />
                                <span class="text-sm font-medium" :class="statusOf(u.status).textColor">{{ statusOf(u.status).label }}</span>
                            </div>
                            <span class="w-12 shrink-0 text-right text-xs text-black/80">{{ formatTime(u.updated_at) }}</span>
                        </div>
                    </template>

                    <div v-if="!loaded" class="py-8 text-center text-sm text-gray-400">読み込み中…</div>
                    <div v-else-if="filteredUsers.length === 0" class="py-8 text-center text-sm text-gray-400">表示するメンバーがいません</div>
                </div>
            </div>
        </div>
    </div>
</template>
