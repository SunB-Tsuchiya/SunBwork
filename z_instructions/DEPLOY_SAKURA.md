# さくらレンタルサーバー デプロイ手順書（AI Agent 向け）

> この手順書は **AI Agent が迷わず安全にデプロイできること** を目的としています。
> 各ステップを上から順に実行し、スキップしないでください。
> **急ぎの場合・小さな修正の場合でも、この手順を省略してはいけません。**

---

## 🚨 最重要警告 — ビルド済みファイルは Git に載せず、rsync で送る（2026-12-23〜）

**経緯:** `public/build`（Vite のビルド結果）を Git で追跡していたため、反映のたびに約 470 ファイルが積み上がり（約 6.3 万ファイル・`.git` 1.1GB）、さくらの `git` がメモリ不足で強制終了されるようになった。また、`VITE_APP_BASE_PATH` を切り替えずにビルドして push し、さくら本番が全画面 404 になった事故もあった。2026-12-23 に、ビルド済みファイルを Git の管理外にし、手元でビルドして `rsync` で送る方式へ変更した（設計: `archived/BUILD_PLAN1.md` / 進捗: `archived/BUILD_MANAGER1.md`）。

### Vue/JS を変更したときの反映手順（4 ステップ）

| ステップ | コマンド | 目的 |
|---|---|---|
| ① | `git push`（ソースのみ） | ソースを GitHub へ |
| ② | `scripts/deploy-assets.sh --dry-run` | 本番用ビルド（`/members` 付き）を `dist-sakura/build` に作り、さくらへ送る内容を確認（書き込みなし） |
| ③ | `scripts/deploy-assets.sh` | 追加のみで `rsync`（先に `assets/`、最後に `manifest.json`） |
| ④ | さくらで反映（下記「さくらの git 取り込み」） | PHP のソースを反映 |

**ルール:**
- ✅ `.env` の `VITE_APP_BASE_PATH` は**書き換えない**。スクリプトがコマンド単位で `/members` を指定する（旧 6 ステップの「切り替え→ビルド→戻す→リビルド」は不要）。
- ✅ スクリプトは、送信前に (a) `manifest.json` の存在、(b) `/members` なしの `/build/assets/` 参照（手元用ビルドの混入）、(c) manifest が指す全ファイルの存在を確認し、問題があれば止まる。
- ❌ `rsync` に `--delete` を付けない（開いたままの画面が古い部品を読んで 404 になる）。
- ❌ ビルド結果（`public/build`、`dist-sakura`）を `git add` / コミットしない（さくら系統では `.gitignore` 済み）。
- ✅ ビルド結果が載るのは「さくら」と「手元の `public/build`（手元用）」だけ。手元用ビルド（`VITE_APP_BASE_PATH` 空）は `public/build` に出力され、本番用とは別物。
- ✅ PHP/Blade/migration のみの変更なら ②③ は不要。
- **古いファイルの整理:** `scripts/deploy-assets.sh --prune`（一覧のみ）→ 内容確認 → `--prune --apply [--max N] [--days D]`。最新 manifest に載っておらず、更新から 30 日を超えたファイルだけを消す。件数が上限（既定 2000）を超えると止まる。
- **移行中の注意:** 手元のブランチがまだ `public/build` を追跡している間（旧系統）は、`git add -A` / `git commit -a` を使わず、`public/build` をコミットしない。追跡解除のコミット（ブランチ `feature/build-untrack-20261223`）を取り込んだブランチで解消する。

---

## 0. 前提確認

| 項目 | 値 |
|---|---|
| ローカル作業ディレクトリ | `/home/tchirosb/SunBWork` |
| ローカル .env の `VITE_APP_BASE_PATH` | **空（`VITE_APP_BASE_PATH=`）** |
| さくら本番 .env の `VITE_APP_BASE_PATH` | `/members` |
| node バージョン | v24（ホスト npm を使用） |
| npm バージョン | v11 |

> ⚠️ **さくら SSH のリポジトリディレクトリ**
> さくら SSH でのデプロイは **`cd ~/SunBWork`** が正しい。
> `~/www/members` はシンボリックリンクが置かれた公開ディレクトリであり、`git pull` や `php artisan` を実行する場所ではない。

---

## 1. 作業前チェック — 未コミット漏れの確認

```bash
# public/build は無視して未コミットを確認
git status --short | grep -v "public/build"
```

**確認すること:**
- Controller / Model / Migration / routes ファイルが漏れていないか
- **`??` で表示される未追跡ファイルも確認する** — `z_instructions/` の新規ファイルは必ずコミット対象に含めること
- `routes/web.php` を変更した場合は **Ziggy 再生成が必要**（→ ステップ2へ）
- 変更なければステップ3へ

---

## 2. routes/web.php を変更した場合のみ — Ziggy 再生成

```bash
docker compose exec laravel bash -lc "php artisan ziggy:generate resources/js/ziggy.js"
```

> Ziggy を再生成しないと `route()` が 404 を返す。忘れずに。

---

## 3. 本番用ビルドの送信（Vue/JS を変更した場合のみ）

> **Vue/JS ファイルを変更していない場合（PHP/Blade/migration のみ）はこのステップを飛ばしてステップ4へ。**
> Node.js はさくらにない。ビルドは必ず手元で行う。ビルドには `vendor`（Ziggy）と `node_modules` が必要。

```bash
# 送る内容の確認（本番用ビルドを作る。さくらへは書き込まない）
scripts/deploy-assets.sh --dry-run

# 問題なければ送信（追加のみ。先に assets、最後に manifest.json）
scripts/deploy-assets.sh
```

- `.env` は触らない。`VITE_APP_BASE_PATH=/members` はスクリプトが指定する。
- ビルド結果は `dist-sakura/build/`（Git 管理外）に出力される。手元用の `public/build` には触れない。
- SSH・rsync はユーザーへ事前にコマンドを提示してから実行する（CLAUDE.md のルール）。

---

## 4. コミット

```bash
# 変更したファイルを明示的に指定してステージング（public/build / dist-sakura は含めない）
git add <変更したController/Model/Migration/routes/Vueファイル> \
        resources/js/ziggy.js   # routes/web.php を変更した場合のみ

# z_instructions/ に新規ファイルがあれば必ず追加
git add z_instructions/   # 新規ドキュメントがあれば

git commit -m "feat/fix: <変更内容の説明>"
```

---

## 5. 手元用ビルド（ローカルの動作確認用。コミットしない）

```bash
npm run build     # .env の VITE_APP_BASE_PATH は空のまま。public/build に出力される（Git 管理外）
```

---

## 6. ユーザーへ伝えるメッセージ（コピペ用）

**SSH 接続先:** `silverlamb759@silverlamb759.sakura.ne.jp`

> ⚠️ **`php artisan migrate` / `php artisan db:seed` はワンライナー SSH で実行すると対話確認を求められて失敗する。**
> **どちらも必ず `--force` を付けること。** `db:seed` も APP_ENV=production では確認プロンプトが出るため、`--force` なしだとワンライナーが `Command cancelled` で失敗する（2026-07-03 に実際に発生）。

### マイグレーションあり（テーブル追加・カラム変更がある場合）

```bash
git push origin main
```

```bash
ssh silverlamb759@silverlamb759.sakura.ne.jp "cd ~/SunBWork && git pull && php artisan migrate --force && php artisan config:clear && php artisan cache:clear"
```

### マイグレーションなし（JS/CSS/PHP のみ変更の場合）

```bash
git push origin main
```

```bash
ssh silverlamb759@silverlamb759.sakura.ne.jp "cd ~/SunBWork && git pull && php artisan config:clear && php artisan cache:clear"
```

### ChangelogSeeder も反映する場合

```bash
ssh silverlamb759@silverlamb759.sakura.ne.jp "cd ~/SunBWork && git pull && php artisan migrate --force && php artisan config:clear && php artisan cache:clear && php artisan db:seed --class=ChangelogSeeder --force"
```

### LabelMasterSeeder など任意のシーダーも反映する場合

```bash
ssh silverlamb759@silverlamb759.sakura.ne.jp "cd ~/SunBWork && git pull && php artisan migrate --force && php artisan config:clear && php artisan cache:clear && php artisan db:seed --class=LabelMasterSeeder --force"
```

> **ワンライナーが失敗する場合の代替手順:** SSH でログインしてから実行する
> ```bash
> ssh silverlamb759@silverlamb759.sakura.ne.jp
> cd ~/SunBWork
> git pull
> php artisan migrate --force
> php artisan db:seed --class=LabelMasterSeeder
> php artisan config:clear && php artisan cache:clear
> ```

---

## さくらの git 取り込み（メモリ不足で `git merge` / `git diff --quiet` が強制終了される場合）

2026-12-23 に `public/build` を追跡から外して以降、さくらの `git` は軽くなった（インデックス 3,313 件・`git status` 0.015 秒）。それでも強制終了される場合に備えた手順:

- 未コミットの確認は `git diff --quiet` ではなく `git status --porcelain -uno`（出力が空ならきれい）。
- 取り込みは、ガード（HEAD が想定どおり・変更ファイルが想定どおり・削除なし）を通してから:
  ```bash
  git fetch origin <branch>
  git diff -z --no-renames --name-only BASE NEW | xargs -0 git checkout NEW --   # ファイル名に空白があるので -z 必須
  git update-ref HEAD NEW
  ```
- `.git/config` にメモリ抑制設定済み（`pack.threads=1`、`pack.windowMemory=64m`、`core.packedGitLimit=128m`、`core.packedGitWindowSize=16m`）。`git gc --auto` が失敗すると `.git/gc.log` が残るので、あれば内容を確認して退避する。

---

## ⚠️ public/ 直下の静的ファイルに関する注意

`~/www/members/` は `~/SunBWork/public/` の**シンボリックリンクではなく実体ディレクトリ**。
`build/` と `storage/` のみがシンボリックリンクとなっている。

**影響するファイル（変更時は手動コピーが必要）:**
- `favicon.ico`
- `favicon.svg`
- `apple-touch-icon.png`
- `robots.txt`
- `public/` 直下に置く任意の静的ファイル

**コピーコマンド（さくら SSH で実行）:**
```bash
cp ~/SunBWork/public/favicon.ico ~/www/members/favicon.ico
cp ~/SunBWork/public/favicon.svg ~/www/members/favicon.svg
cp ~/SunBWork/public/apple-touch-icon.png ~/www/members/apple-touch-icon.png
```

> `public/build/` 配下のアセットは、`~/www/members/build/` が `~/SunBWork/public/build/` へのシンボリックリンクなので、`scripts/deploy-assets.sh` で `~/SunBWork/public/build/` へ送れば自動で反映される（コピー不要）。

---

## ステップ全体のフロー図

```
[ステップ1] git status 確認
     ↓ routes/web.php 変更あり?
     Yes → [ステップ2] Ziggy 再生成
     No  ↓
[ステップ3] scripts/deploy-assets.sh --dry-run → 問題なければ scripts/deploy-assets.sh
     ↓ ビルド成功・安全確認 OK?
     No → エラーを調査・修正してからやり直し（/members なしの参照があれば送信前に止まる）
     Yes ↓
[ステップ4] git add + git commit（public/build は含めない）
     ↓
[ステップ6] push → さくらの git 取り込み（下記）をユーザーへ伝える
```

---

## よくあるミスと対処

### ミス1: 手元用ビルド（`/members` なし）を本番へ送ろうとした

**症状:** さくらの全画面で 404（`/build/assets/…` を読みに行く）。
**対策:** `scripts/deploy-assets.sh` は、`/members` が付いていない `/build/assets/` の参照を見つけると、送信前に止まる。`rsync` を手で実行せず、必ずスクリプトを使う。
**もし送ってしまったら:** 本番用ビルドを `scripts/deploy-assets.sh` でもう一度送る（`manifest.json` が本番用に戻れば直る）。

---

### ミス2: ビルドが EACCES Permission denied で失敗する

**原因:** Docker コンテナ内でビルドした場合、`public/build/assets/` が root 所有になる。

**対処:**
```bash
sudo chown -R $USER:$USER public/build/
sudo chmod -R 755 public/build/assets
npm run build
```

---

### ミス3: routes/web.php を変更したのに Ziggy 再生成を忘れた

**症状:** `route('xxx.yyy')` が undefined になる、または古いURLを返す。

**対処:**
```bash
docker compose exec laravel bash -lc "php artisan ziggy:generate resources/js/ziggy.js"
# ziggy.js をステージングし直してコミット・ビルドをやり直す
git add resources/js/ziggy.js
git commit -m "fix: Ziggy 再生成"
# → ステップ3からやり直し
```

---

### ミス4: さくらで php artisan migrate を忘れた

**症状:** ローカルは正常に動くが、さくら本番でページが壊れる（500 ではなく props が空になるなど）。

**対処:** さくら SSH でマイグレーションを実行:
```bash
cd ~/SunBWork
php artisan migrate --force
php artisan config:clear
```

### ミス5（追加）: SSH ワンライナーで migrate が対話確認を求めて失敗する

**症状:** `ssh ... "... && php artisan migrate && ..."` を実行すると、本番環境保護の確認入力を求めて止まる。

**対処:** `--force` を付ける（ワンライナー時は必須）:
```bash
# NG
ssh host "cd ~/SunBWork && php artisan migrate && ..."

# OK
ssh host "cd ~/SunBWork && php artisan migrate --force && ..."
```
または SSH でログインしてから対話的に実行する。

---

### ミス5: ナビゲーションで window.location.href をハードコードした

**症状:** ローカルは動くが、さくら本番（`/members` ベースパス）で 404 になる。

**対処:** 必ず Ziggy の `route()` を使う:
```js
// NG
window.location.href = `/events/${id}`;

// OK
window.location.href = route('events.show', { event: id });
router.get(route('events.show', { event: id })); // Inertia 遷移が望ましい
```

---

### ミス6: CSRF トークンをクッキーから取得している

**症状:** さくら本番で 419 エラー（`XSRF-TOKEN` クッキーが発行されない）。

**対処:** meta tag から取得する:
```js
// NG
const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
headers: { 'X-XSRF-TOKEN': match ? decodeURIComponent(match[1]) : '' }

// OK
const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }
```

---

### ミス7: `~/www/members/storage/` シンボリックリンクが存在しない

**症状:** `Storage::disk('public')` で保存した画像（prepress/jobticker 等）の URL が
`https://sun-brain.co.jp/members/storage/...` の形式になるが、404 エラーになる。

**原因:** `php artisan storage:link` は `~/SunBWork/public/storage/` を作成するが、
さくらの公開ディレクトリは `~/www/members/` なのでそこには届かない。

**対処:** さくら SSH で以下を一度だけ実行:
```bash
ln -s ~/SunBWork/storage/app/public ~/www/members/storage
```

---

## さくら本番 .env の重要設定（参考）

```env
APP_URL=https://sun-brain.co.jp/members
ASSET_URL=https://sun-brain.co.jp/members
VITE_APP_BASE_PATH=/members
APP_DEBUG=false
```

---

## ローカル .env の重要設定（参考）

```env
APP_URL=http://localhost:8000
VITE_APP_BASE_PATH=          # 空にする（行自体は残す）
SESSION_SECURE_COOKIE=false
SESSION_SAME_SITE=lax
```

---

## さくらサーバー構成（参考）

| パス | 役割 |
|---|---|
| `~/SunBWork/` | Laravel ルート |
| `~/www/members/` | 公開ディレクトリ（`index.php` のパスが通常と異なる） |
| `~/www/members/build/` | `~/SunBWork/public/build/` へのシンボリックリンク |
| `~/www/members/storage/` | `~/SunBWork/storage/app/public/` へのシンボリックリンク（要手動作成） |

---

## 初回セットアップ（さくら SSH で一度だけ実行）

通常の `php artisan storage:link` は `~/SunBWork/public/storage/` を作成するが、
さくらの公開ディレクトリは `~/www/members/` であるため、別途シンボリックリンクが必要。

```bash
# storage シンボリックリンク（初回のみ）
ln -s ~/SunBWork/storage/app/public ~/www/members/storage

# 確認
ls -la ~/www/members/
# → storage -> /home/ユーザー名/SunBWork/storage/app/public
```

**これがないと `Storage::disk('public')` で保存した画像（prepress/jobticker 等）が
`/members/storage/...` の URL で 404 になる。**

---

## デプロイ後の確認ポイント

1. ブラウザで `https://sun-brain.co.jp/members` にアクセスしてログイン可能か
2. JS / CSS が 404 になっていないか（DevTools → Network）
3. `php artisan migrate` が必要だった場合、関連機能が正常に動作するか
4. ローカル環境の `.env` が `VITE_APP_BASE_PATH=`（空）に戻っているか確認

---

---

## NSystem データのデプロイ（JSON・Excel）

NSystem の問題データと Mコードリスト Excel は `.gitignore` 管理外のため  
**git push では本番に届かない**。ローカルでデータを更新した後は別途転送が必要。

詳細手順は `z_instructions/NSYSTEM_GUIDE.md` のセクション10を参照。

**ショートカット手順（全部まとめて実行する場合）:**

```bash
# 1. JSON 転送（36MB・1352件）
rsync -az /home/w229/SunBwork/storage/app/private/n_import/ \
  silverlamb759@silverlamb759.sakura.ne.jp:~/SunBWork/storage/app/private/n_import/

# 2. Excel 転送（5ファイル）
scp /home/w229/SunBwork/z_NDBSystem/Nコードリスト*.xlsx \
  silverlamb759@silverlamb759.sakura.ne.jp:~/SunBWork/z_NDBSystem/

# 3. phpspreadsheet 確認（PHP 8.2 のため --ignore-platform-reqs が必要）
ssh silverlamb759@silverlamb759.sakura.ne.jp \
  "cd ~/SunBWork && composer install --no-interaction --ignore-platform-reqs 2>&1 | tail -3"

# 4. import 実行
ssh silverlamb759@silverlamb759.sakura.ne.jp \
  "cd ~/SunBWork && php artisan n-system:import --force 2>&1"
```

> ⚠️ JSON は `storage/app/private/n_import/`（`private` が必須）。`storage/app/n_import/` では動かない。

---

*このドキュメントは `/home/tchirosb/SunBWork/CLAUDE.md` のデプロイセクションをもとに作成。*
*最新情報は CLAUDE.md を正とすること。*
