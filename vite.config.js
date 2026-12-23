import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const basePath = env.VITE_APP_BASE_PATH ? `${env.VITE_APP_BASE_PATH}/build/` : '/build/';

    // 本番（さくら）用ビルドの出力先。scripts/deploy-assets.sh が VITE_OUT_DIR=dist-sakura/build を指定する（BUILD_PLAN1.md）。
    // 未指定なら従来どおり public/build（手元用。Git 管理外）
    const outDir = env.VITE_OUT_DIR || undefined;

    return {
        base: basePath,
        build: outDir ? { outDir, emptyOutDir: true } : {},
        plugins: [
            laravel({
                input: 'resources/js/app.js',
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
        ],
        server: {
            port: 5174,
        },
    };
});