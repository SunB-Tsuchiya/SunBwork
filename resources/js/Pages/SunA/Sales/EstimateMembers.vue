<script setup>
import AccessSettings from '@/Components/Ondemand/AccessSettings.vue';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps({
    users: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
});
</script>

<template>
    <AppLayout title="サンエー見積 表示設定">
        <template #header>
            <h2 class="text-base font-semibold leading-tight text-gray-800 sm:text-xl">サンエー見積 表示設定</h2>
        </template>

        <AccessSettings :users="users" :departments="departments" :has-master="false"
            save-route="superadmin.suna_estimate_access.update" column-label="使う" count-label="使える人">
            <template #note>
                <p class="text-sm text-gray-500">
                    サンエー印刷に登録している人のうち、ON にした人だけが、営業の「見積」を使えます（所属部署は問いません。初めは全員 OFF です）。<br>
                    SuperAdmin は、サンエー印刷に切り替えると、設定に関わらず使えます。変更したら、「保存する」を押してください。
                </p>
            </template>
        </AccessSettings>
    </AppLayout>
</template>
