import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';

// 売上分析の「合計／サンエー印刷経由／独自受注」の切り替え（SBDIRECT_PLAN1.md §10）。
// 選択は全画面で共通。画面を移っても、再読み込みしても続くように、このモジュールと sessionStorage で持つ。
// サン・ブレーン以外の会社では使わない（サーバー側も常に合計として扱う）。
export const ORDER_CHANNELS = [
    { value: 'all', label: '合計' },
    { value: 'standard', label: 'サンエー印刷経由' },
    { value: 'direct', label: '独自受注' },
];
export const orderChannelLabel = (value) => ORDER_CHANNELS.find((c) => c.value === value)?.label ?? value;

const STORAGE_KEY = 'sales_analysis.order_channel';
const isValid = (value) => ORDER_CHANNELS.some((c) => c.value === value);
const restore = () => {
    try {
        const saved = sessionStorage.getItem(STORAGE_KEY);
        return isValid(saved) ? saved : 'all';
    } catch {
        return 'all';
    }
};

const orderChannel = ref(restore());
const setOrderChannel = (value) => {
    if (!isValid(value)) return;
    orderChannel.value = value;
    try {
        sessionStorage.setItem(STORAGE_KEY, value);
    } catch {
        // 保存できなくても、画面を開いている間は続く
    }
};

export function useOrderChannel() {
    const page = usePage();
    const supportsOrderChannels = computed(() => !!page.props.supportsOrderChannels);
    // 経由・独自の内訳（列・積み上げ）を出すのは、合計を見ているときだけ
    const showChannelBreakdown = computed(() => supportsOrderChannels.value && orderChannel.value === 'all');

    return { orderChannel, setOrderChannel, supportsOrderChannels, showChannelBreakdown };
}

// 売上分析の集計APIを呼ぶ axios。選択中の経路を必ず付ける（付け忘れると、見出しと違う数字が出るため）
export const salesApi = axios.create();

salesApi.interceptors.request.use((config) => ({
    ...config,
    params: { ...config.params, order_channel: orderChannel.value },
}));

// 切り替えたあとに、切り替え前の応答が遅れて届いても使わない（呼び出し元は待ち続けるだけで、表示には影響しない）
const isStale = (config) => config?.params?.order_channel !== undefined && config.params.order_channel !== orderChannel.value;
const ignore = () => new Promise(() => {});
salesApi.interceptors.response.use(
    (response) => (isStale(response.config) ? ignore() : response),
    (error) => (isStale(error.config) ? ignore() : Promise.reject(error)),
);
