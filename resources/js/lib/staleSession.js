// ログイン切れ（401）・認証トークン不一致（419）の案内。
// 勝手に再読み込みすると入力中の内容が消えてログイン画面になるため、画面を残して利用者に選んでもらう。

const OVERLAY_ID = 'sbw-stale-session';
let dismissed = false;

/**
 * @param {number} status HTTP ステータス
 * @param {boolean} force 一度閉じた後でも再表示する（画面操作による通信のとき）
 */
export function showStaleSessionNotice(status, force = false) {
    if (document.getElementById(OVERLAY_ID) || (dismissed && !force)) return;

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        node.className = className;
        if (text) node.textContent = text;
        return node;
    };

    const overlay = el('div', 'fixed inset-0 z-[9999] flex items-center justify-center bg-black/50 p-4');
    overlay.id = OVERLAY_ID;
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');

    const box = el('div', 'w-full max-w-md rounded bg-white p-6 shadow-xl');
    box.append(
        el('h2', 'text-lg font-bold text-red-700', `通信エラーが発生しました（${status}）`),
        el('p', 'mt-3 text-sm text-gray-700', 'ログインの有効期限が切れたため、直前の操作は完了していません。'),
        el('p', 'mt-2 text-sm text-gray-700', '再読み込みすると入力中の内容が消える場合があります。必要な文章は「閉じる」を押してコピーしてから、再読み込みしてください。'),
    );

    const actions = el('div', 'mt-5 flex justify-end gap-3');
    const close = el('button', 'rounded bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300', '閉じる');
    close.type = 'button';
    close.addEventListener('click', () => {
        dismissed = true;
        overlay.remove();
    });
    const reload = el('button', 'rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700', '再読み込み');
    reload.type = 'button';
    reload.addEventListener('click', () => window.location.reload());
    actions.append(close, reload);

    box.append(actions);
    overlay.append(box);
    document.body.append(overlay);
    reload.focus();
}
