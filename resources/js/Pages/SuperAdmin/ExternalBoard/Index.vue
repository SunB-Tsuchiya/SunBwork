<script setup>
// 在籍ボード 外部公開の管理（SuperAdmin 限定）。設計: z_instructions/EXTBOARD_PLAN1.md
import AppLayout from '@/layouts/AppLayout.vue';
import SuperAdminNavigationTabs from '@/Components/Tabs/SuperAdminNavigationTabs.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    setting: { type: Object, required: true },
    url: { type: String, required: true },
    sessions: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({ active_devices: 0, active_emails: 0 }) },
    approvals: { type: Array, default: () => [] },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

// 設定フォーム（許可ドメインは1行に1つのテキストで編集する）
const form = useForm({
    is_enabled: props.setting.is_enabled,
    domainsText: (props.setting.allowed_domains ?? []).join('\n'),
    session_days: props.setting.session_days,
});

function save() {
    form
        .transform((d) => ({
            is_enabled: d.is_enabled,
            allowed_domains: d.domainsText.split(/\r?\n|,/).map((s) => s.trim()).filter(Boolean),
            session_days: d.session_days,
        }))
        .put(route('superadmin.external_board.update'), { preserveScroll: true });
}

function revokeAll() {
    if (!window.confirm('すべての端末の記憶を失効します。次回は全員がメール認証をやり直す必要があります。よろしいですか？')) return;
    router.post(route('superadmin.external_board.revoke_all'), {}, { preserveScroll: true });
}

function revokeOne(s) {
    if (!window.confirm(`${s.email} の端末を失効します。よろしいですか？`)) return;
    router.post(route('superadmin.external_board.sessions.revoke', { session: s.id }), {}, { preserveScroll: true });
}

// 手動承認（コードメールが届かない人向け）
const approvalForm = useForm({ email: '' });
function addApproval() {
    approvalForm.post(route('superadmin.external_board.approvals.store'), {
        preserveScroll: true,
        onSuccess: () => approvalForm.reset(),
    });
}
function revokeApproval(a) {
    if (!window.confirm(`${a.email} の登録を取り消します。よろしいですか？`)) return;
    router.post(route('superadmin.external_board.approvals.revoke', { approval: a.id }), {}, { preserveScroll: true });
}

const APPROVAL_STATUS = {
    pending: { text: '未使用', cls: 'bg-blue-100 text-blue-700' },
    used: { text: '使用済み', cls: 'bg-green-100 text-green-700' },
    expired: { text: '期限切れ', cls: 'bg-gray-100 text-gray-500' },
    revoked: { text: '取り消し', cls: 'bg-red-100 text-red-600' },
};

// URL コピー
const copied = ref(false);
async function copyUrl() {
    try {
        await navigator.clipboard.writeText(props.url);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2000);
    } catch (_) {
        window.prompt('URL をコピーしてください', props.url);
    }
}

const STATUS = {
    active: { text: '有効', cls: 'bg-green-100 text-green-700' },
    expired: { text: '期限切れ', cls: 'bg-gray-100 text-gray-500' },
    revoked: { text: '失効済み', cls: 'bg-red-100 text-red-600' },
    blocked_domain: { text: '許可外ドメイン', cls: 'bg-orange-100 text-orange-700' },
};
</script>

<template>
    <AppLayout title="在籍ボード外部公開">
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">在籍ボード外部公開</h2>
        </template>
        <template #tabs>
            <SuperAdminNavigationTabs active="external_board" />
        </template>

        <div class="space-y-4">
            <div v-if="flash.success" class="flex items-center gap-2 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
                <span>✔</span><span>{{ flash.success }}</span>
            </div>

            <!-- 公開URL -->
            <div class="rounded bg-white p-6 shadow">
                <h3 class="text-base font-semibold text-gray-800">公開URL</h3>
                <p class="mt-1 text-sm text-gray-600">
                    サン・ブレーンの在籍ボードを、社外（許可ドメインのメールアドレスを持つ人）が閲覧できる URL です。
                    メール認証は初回の1回だけで、以降はブラウザが記憶します。
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <input
                        :value="url"
                        readonly
                        class="min-w-0 flex-1 rounded border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-sm text-gray-700"
                        @focus="$event.target.select()"
                    />
                    <button type="button" class="whitespace-nowrap rounded bg-gray-200 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300" @click="copyUrl">
                        {{ copied ? 'コピーしました' : 'URLをコピー' }}
                    </button>
                </div>
                <p v-if="!setting.is_enabled" class="mt-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                    現在、外部公開は<strong>停止中</strong>です（このURLを開いても認証できません）。
                </p>
                <p class="mt-3 text-xs text-gray-500">
                    ※ 在籍ボードの「コメント欄」の内容がそのまま外部に見えます。外部に見せたくない情報は書かないよう、社内に周知してください。
                </p>
            </div>

            <!-- 手動承認 -->
            <div class="rounded bg-white p-6 shadow">
                <h3 class="text-base font-semibold text-gray-800">メールが届かない人の登録</h3>
                <p class="mt-1 text-sm text-gray-600">
                    登録した人は、公開URLでメールアドレスを入力するだけで入れます（コード不要）。
                    使えるのは登録から24時間以内の1回だけです。一度入ったブラウザは記憶されます。
                </p>
                <form class="mt-3 flex flex-wrap items-center gap-2" @submit.prevent="addApproval">
                    <input
                        v-model="approvalForm.email"
                        type="email"
                        required
                        aria-label="登録するメールアドレス"
                        class="w-full max-w-sm rounded border border-gray-300 px-3 py-2 text-sm focus:border-yellow-500 focus:outline-none focus:ring-1 focus:ring-yellow-500"
                    />
                    <button
                        type="submit"
                        :disabled="approvalForm.processing"
                        class="whitespace-nowrap rounded bg-yellow-600 px-4 py-2 text-sm font-medium text-white hover:bg-yellow-700 disabled:opacity-50"
                    >登録する</button>
                </form>
                <p class="mt-1 text-xs text-gray-500">例：taro@suna.co.jp（許可ドメインのアドレスのみ）</p>
                <p v-if="approvalForm.errors.email" class="mt-1 text-sm text-red-600">{{ approvalForm.errors.email }}</p>

                <div v-if="approvals.length" class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">メールアドレス</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">登録日時</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">期限</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">使用日時</th>
                                <th class="px-3 py-2 text-center text-xs font-medium text-gray-500">状態</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="a in approvals" :key="a.id" class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-medium text-gray-900">{{ a.email }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ a.created_at }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ a.expires_at }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ a.used_at ?? '—' }}</td>
                                <td class="px-3 py-2 text-center">
                                    <span :class="['inline-block rounded-full px-2 py-0.5 text-xs font-semibold', APPROVAL_STATUS[a.status]?.cls]">
                                        {{ APPROVAL_STATUS[a.status]?.text ?? a.status }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <button
                                        v-if="a.status === 'pending'"
                                        type="button"
                                        class="text-xs text-red-600 underline hover:text-red-800"
                                        @click="revokeApproval(a)"
                                    >取り消し</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 設定 -->
            <form class="rounded bg-white p-6 shadow" @submit.prevent="save">
                <h3 class="text-base font-semibold text-gray-800">設定</h3>

                <div class="mt-4 space-y-5">
                    <div>
                        <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                            <input v-model="form.is_enabled" type="checkbox" class="rounded border-gray-300 text-yellow-600 focus:ring-yellow-500" />
                            外部公開を有効にする
                        </label>
                        <p class="mt-1 text-xs text-gray-500">オフにすると、記憶済みの端末も含めて直ちに閲覧できなくなります（緊急停止用）。</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="domains">許可するメールドメイン</label>
                        <textarea
                            id="domains"
                            v-model="form.domainsText"
                            rows="3"
                            class="mt-1 block w-full max-w-sm rounded border border-gray-300 px-3 py-2 font-mono text-sm focus:border-yellow-500 focus:outline-none focus:ring-1 focus:ring-yellow-500"
                        />
                        <p class="mt-1 text-xs text-gray-500">
                            1行に1つ入力します。例：<span class="font-mono">suna.co.jp</span>（@ は不要）。
                            このドメインのメールアドレスを持つ人は、誰でも認証できます。ドメインを外すと、そのドメインの記憶済み端末も見られなくなります。
                        </p>
                        <p v-if="form.errors.allowed_domains" class="mt-1 text-sm text-red-600">{{ form.errors.allowed_domains }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="days">記憶の有効日数</label>
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                id="days"
                                v-model.number="form.session_days"
                                type="number"
                                min="1"
                                max="365"
                                class="w-24 rounded border border-gray-300 px-3 py-2 text-sm focus:border-yellow-500 focus:outline-none focus:ring-1 focus:ring-yellow-500"
                            />
                            <span class="text-sm text-gray-600">日</span>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">例：90。ボードを開くたびに、この日数だけ延長されます（1〜365）。</p>
                        <p v-if="form.errors.session_days" class="mt-1 text-sm text-red-600">{{ form.errors.session_days }}</p>
                    </div>
                </div>

                <div class="mt-6">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded bg-yellow-600 px-4 py-2 text-sm font-medium text-white hover:bg-yellow-700 disabled:opacity-50"
                    >保存する</button>
                </div>
            </form>

            <!-- 閲覧端末 -->
            <div class="rounded bg-white p-6 shadow">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-gray-800">閲覧している端末</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            有効な端末 {{ summary.active_devices }} 台（{{ summary.active_emails }} 人）／ 直近 100 件を表示
                        </p>
                        <p v-if="setting.revoked_before" class="mt-1 text-xs text-gray-500">
                            最後の一括失効：{{ setting.revoked_before }}（これ以前に認証した端末は無効）
                        </p>
                    </div>
                    <button
                        type="button"
                        class="whitespace-nowrap rounded bg-red-600 px-3 py-2 text-sm font-medium text-white hover:bg-red-700"
                        @click="revokeAll"
                    >全端末を失効する</button>
                </div>

                <div v-if="sessions.length === 0" class="py-8 text-center text-sm text-gray-400">まだ閲覧した端末はありません。</div>

                <div v-else class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">メールアドレス</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">最終閲覧</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">記憶の期限</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500">IP / 端末</th>
                                <th class="px-3 py-2 text-center text-xs font-medium text-gray-500">状態</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="s in sessions" :key="s.id" class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-medium text-gray-900">{{ s.email }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ s.last_used_at ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ s.expires_at }}</td>
                                <td class="px-3 py-2 text-xs text-gray-500">
                                    <div class="font-mono">{{ s.ip ?? '—' }}</div>
                                    <div class="max-w-xs break-words">{{ s.user_agent }}</div>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <span :class="['inline-block rounded-full px-2 py-0.5 text-xs font-semibold', STATUS[s.status]?.cls]">
                                        {{ STATUS[s.status]?.text ?? s.status }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <button
                                        v-if="s.status === 'active'"
                                        type="button"
                                        class="text-xs text-red-600 underline hover:text-red-800"
                                        @click="revokeOne(s)"
                                    >失効</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
