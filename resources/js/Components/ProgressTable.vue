<template>
  <div>
    <!-- トグルバー -->
    <div v-if="topLevelGroups.length > 0" ref="toggleBarRef" class="sticky top-0 z-30 flex flex-wrap items-center gap-2 border-b border-gray-100 bg-white px-2 py-1.5">
      <span class="text-xs text-gray-500">表示切替：</span>
      <button
        v-for="grp in topLevelGroups"
        :key="grp.key"
        type="button"
        class="rounded border px-2 py-0.5 text-xs transition-colors"
        :class="collapsedGroups.has(grp.key)
          ? 'border-gray-300 bg-white text-gray-500 hover:bg-gray-50'
          : 'border-indigo-300 bg-indigo-50 text-indigo-700 hover:bg-indigo-100'"
        @click="toggleGroup(grp.key)"
      >
        {{ collapsedGroups.has(grp.key) ? '▶' : '▼' }} {{ grp.label }}
      </button>
    </div>

    <table class="min-w-full border-collapse text-sm">
      <!-- ── 多段ヘッダー ── -->
      <thead class="sticky z-20" :style="{ top: theadTop }">
        <tr v-for="(headerRow, depth) in headerRows" :key="depth" class="bg-gray-50">
          <!-- 行ラベル列（最初の thead 行にのみ rowspan で表示） -->
          <th
            v-if="depth === 0"
            :rowspan="maxDepth"
            class="sticky left-0 z-30 border border-gray-300 bg-gray-100 px-3 py-2 text-left text-xs font-semibold text-gray-600 align-middle"
          >
            台割
          </th>
          <th
            v-for="cell in headerRow"
            :key="cell.key"
            :colspan="cell.colspan"
            :rowspan="cell.rowspan"
            class="border border-gray-300 px-2 py-1.5 text-center text-xs font-semibold text-gray-700 align-middle whitespace-nowrap"
            :class="cell.isCollapsed ? 'bg-gray-100 text-gray-400 cursor-pointer hover:bg-gray-200' : ''"
            @click="cell.isCollapsed ? toggleGroup(cell.key) : undefined"
          >
            <span v-if="cell.isCollapsed" class="flex items-center justify-center gap-1">
              <span>▶</span>
              <span>{{ cell.label }}</span>
            </span>
            <span v-else class="flex flex-col items-center gap-0.5 leading-tight">
              <span>{{ cell.label }}</span>
              <span v-if="groupProgressMap[cell.key]" class="text-xs font-normal text-gray-400">
                {{ groupProgressMap[cell.key].done }}/{{ groupProgressMap[cell.key].total }}
              </span>
            </span>
          </th>
        </tr>
      </thead>

      <!-- ── データ行 ── -->
      <tbody>
        <tr v-if="rows.length === 0">
          <td :colspan="leafCount + 1" class="border border-gray-200 px-3 py-4 text-center text-gray-400">
            行がありません
          </td>
        </tr>

        <template v-for="row in displayRows" :key="row.id">
          <!-- グループ見出し行（全colspan） -->
          <tr v-if="row._isGroup" class="bg-indigo-50">
            <td
              :colspan="leafCount + 1"
              class="border border-gray-200 px-3 py-1.5 text-xs font-semibold text-indigo-700"
            >
              {{ row.label }}
            </td>
          </tr>

          <!-- データ行 -->
          <tr v-else class="hover:bg-gray-50">
            <!-- 行ラベル -->
            <td
              class="sticky left-0 z-10 border border-gray-200 bg-gray-50 px-3 py-1.5 font-medium text-gray-700 whitespace-nowrap align-middle"
              :class="row._isChild ? 'pl-6' : ''"
            >
              <div class="flex flex-col gap-0.5">
                <div class="flex items-center gap-2">
                  <span>{{ row.label }}</span>
                  <template v-if="editMode">
                    <button
                      type="button"
                      class="text-xs text-blue-500 hover:underline"
                      @click="emit('edit-row', row)"
                    >
                      編集
                    </button>
                    <button
                      type="button"
                      class="text-xs text-red-400 hover:underline"
                      @click="emit('delete-row', row)"
                    >
                      削除
                    </button>
                  </template>
                </div>
                <!-- 完了率バッジ（2行目） -->
                <template v-if="!editMode && rowCompletionMap[row.id] && rowCompletionMap[row.id].total > 0">
                  <span
                    class="inline-flex w-fit rounded-full border px-2 py-0.5 text-xs font-semibold"
                    :class="rowCompletionMap[row.id].done === rowCompletionMap[row.id].total
                      ? 'border-green-400 bg-green-100 text-green-700'
                      : 'border-indigo-200 bg-indigo-50 text-indigo-600'"
                  >進捗: {{ rowCompletionMap[row.id].done }}/{{ rowCompletionMap[row.id].total }}</span>
                </template>
              </div>
            </td>

            <!-- セル群 -->
            <template v-for="leaf in leafCols" :key="leaf.key">
              <!-- サマリーセル（折りたたみ時） -->
              <td
                v-if="leaf._isSummary"
                class="border border-gray-200 bg-gray-50 px-3 py-1.5 text-center align-middle text-xs text-gray-500 cursor-pointer hover:bg-gray-100"
                @click="toggleGroup(leaf.key)"
              >
                {{ groupSummary(row.id, leaf.key) }}
              </td>
              <!-- 通常セル -->
              <ProgressCell
                v-else
                :cell="getCellData(row.id, leaf.key)"
                :col-def="leaf"
                :row-id="row.id"
                :can-edit="canEdit && !editMode"
                :job-link-only="jobLinkOnly"
                :auth-user-id="authUserId"
                :users="users"
                :subcontractors="subcontractors"
                :stages="stages"
                :sizes="sizes"
                :assignments="assignments"
                :work-item-types="workItemTypes"
                :project-schedules="projectSchedules"
                :locked-user-id="lockedUserIdForCell(row.id, leaf.key, leaf.type)"
                :locked-subcontractor-id="lockedSubcontractorIdForCell(row.id, leaf.key, leaf.type)"
                @update="emit('cell-update', $event)"
                @job-link-open="emit('job-link-open', $event)"
                @job-link-detail="emit('job-link-detail', $event)"
                @complete-assignment="emit('complete-assignment', $event)"
                @proof-request-open="emit('proof-request-open', $event)"
                @proof-direct-complete="emit('proof-direct-complete', $event)"
                @worker-complete="emit('worker-complete', $event)"
                @worker-job-register="emit('worker-job-register', $event)"
                @worker-job-detail="emit('worker-job-detail', $event)"
                @schedlink-complete="emit('schedlink-complete', $event)"
                @note-save="emit('note-save', $event)"
                @cell-skip="emit('cell-skip', $event)"
                @proof-request-cancel="emit('proof-request-cancel', $event)"
                @proof-request-extend-deadline="emit('proof-request-extend-deadline', $event)"
              />
            </template>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { isStageConfirmed, isStageSkipped } from '@/utils/progressStage';
import { computed, reactive, ref, onMounted, onUpdated } from 'vue';
import ProgressCell from '@/Components/ProgressCell.vue';

const props = defineProps({
  rows: { type: Array, default: () => [] },
  columnConfig: { type: Array, default: () => [] },
  cells: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
  subcontractors: { type: Array, default: () => [] },
  stages: { type: Array, default: () => [] },
  sizes: { type: Array, default: () => [] },
  assignments: { type: Array, default: () => [] },
  workItemTypes: { type: Array, default: () => [] },
  projectSchedules: { type: Array, default: () => [] },
  canEdit: { type: Boolean, default: false },
  editMode: { type: Boolean, default: false },
  jobLinkOnly: { type: Boolean, default: false },
  authUserId: { type: [Number, String, null], default: null },
});

const emit = defineEmits(['cell-update', 'edit-row', 'delete-row', 'job-link-open', 'job-link-detail', 'complete-assignment', 'proof-request-open', 'proof-direct-complete', 'worker-complete', 'worker-job-register', 'worker-job-detail', 'schedlink-complete', 'note-save', 'cell-skip', 'proof-request-cancel', 'proof-request-extend-deadline']);

// トグルバーの高さ分だけ thead を下にオフセット
const toggleBarRef = ref(null);
const theadTop = ref('0px');

function updateTheadTop() {
  theadTop.value = toggleBarRef.value ? `${toggleBarRef.value.offsetHeight}px` : '0px';
}
onMounted(updateTheadTop);
onUpdated(updateTheadTop);

// ── 行ツリー展開（parent_id を使って表示順に並べる） ────────
const displayRows = computed(() => {
  const childrenOf = {};
  for (const r of props.rows) {
    if (r.parent_id) {
      (childrenOf[r.parent_id] ??= []).push(r);
    }
  }
  const result = [];
  for (const row of props.rows.filter((r) => !r.parent_id)) {
    const children = childrenOf[row.id] ?? [];
    if (children.length > 0) {
      result.push({ ...row, _isGroup: true });
      for (const child of children) {
        result.push({ ...child, _isChild: true });
      }
    } else {
      result.push(row);
    }
  }
  return result;
});

// ── 折りたたみ状態 ──────────────────────────────────────────
const collapsedGroups = reactive(new Set());

const topLevelGroups = computed(() =>
  props.columnConfig.filter((n) => n.children && n.children.length > 0)
);

function toggleGroup(key) {
  if (collapsedGroups.has(key)) {
    collapsedGroups.delete(key);
  } else {
    collapsedGroups.add(key);
  }
}

// ── リーフ列を列挙（折りたたみ考慮）─────────────────────────
function collectLeaves(nodes) {
  const leaves = [];
  for (const node of nodes) {
    if (!node.children || node.children.length === 0) {
      leaves.push(node);
    } else {
      leaves.push(...collectLeaves(node.children));
    }
  }
  return leaves;
}

// トップレベルのグループ内の全リーフキーを収集
function collectLeavesOfGroup(node) {
  return collectLeaves(node.children ?? []);
}

const leafCols = computed(() => {
  const result = [];
  for (const node of props.columnConfig) {
    const isGroup = node.children && node.children.length > 0;
    if (!isGroup) {
      result.push(node);
    } else if (collapsedGroups.has(node.key)) {
      // 折りたたみ中 → サマリー擬似列を1つ追加
      result.push({ key: node.key, label: node.label, type: '_summary', _isSummary: true, _groupNode: node });
    } else {
      result.push(...collectLeaves(node.children));
    }
  }
  return result;
});

const leafCount = computed(() => leafCols.value.length);

// ── ツリーの最大深さ ──────────────────────────────────────
function calcMaxDepth(nodes, depth = 1) {
  let max = depth;
  for (const node of nodes) {
    if (node.children?.length && !collapsedGroups.has(node.key)) {
      max = Math.max(max, calcMaxDepth(node.children, depth + 1));
    }
  }
  return max;
}

const maxDepth = computed(() => calcMaxDepth(props.columnConfig));

// ── リーフ数（colspan 計算用）──────────────────────────────
function countLeaves(node) {
  if (collapsedGroups.has(node.key)) return 1;
  if (!node.children || node.children.length === 0) return 1;
  return node.children.reduce((sum, c) => sum + countLeaves(c), 0);
}

// ── 各深さのヘッダーセル配列を生成 ────────────────────────
const headerRows = computed(() => {
  const depth = maxDepth.value;
  const result = Array.from({ length: depth }, () => []);

  function walk(nodes, currentDepth) {
    for (const node of nodes) {
      const isCollapsed = collapsedGroups.has(node.key);
      const isLeaf = !node.children || node.children.length === 0 || isCollapsed;
      const colspan = isLeaf ? 1 : countLeaves(node);
      const rowspan = isLeaf ? depth - currentDepth + 1 : 1;
      result[currentDepth - 1].push({
        key: node.key,
        label: node.label,
        colspan,
        rowspan,
        isCollapsed,
      });
      if (!isLeaf) {
        walk(node.children, currentDepth + 1);
      }
    }
  }

  walk(props.columnConfig, 1);
  return result;
});

// ── セルデータ取得 ────────────────────────────────────────
const cellMap = computed(() => {
  const map = {};
  for (const c of props.cells) {
    map[`${c.row_id}_${c.col_key}`] = c;
  }
  return map;
});

function getCellData(rowId, colKey) {
  return cellMap.value[`${rowId}_${colKey}`] ?? {};
}

/** 同じ親グループ内の子ノード一覧を返す（見つからなければ null） */
function getSiblingNodes(nodes, key) {
  for (const node of nodes) {
    if (node.children?.length) {
      if (node.children.some((c) => c.key === key)) return node.children;
      const found = getSiblingNodes(node.children, key);
      if (found) return found;
    }
  }
  return null;
}

/**
 * user 型セルに対して、同グループの joblink セルの assignment_user_id を返す。
 * 外注先ジョブ（subcontractor_id あり）の場合は null（user_id はCoordinator自身なのでロック不要）。
 */
function lockedUserIdForCell(rowId, colKey, colType) {
  if (colType !== 'user') return null;
  const siblings = getSiblingNodes(props.columnConfig, colKey);
  if (!siblings) return null;
  const joblinkLeaves = collectLeaves(siblings).filter((l) => l.type === 'joblink');
  for (const jl of joblinkLeaves) {
    const cell = cellMap.value[`${rowId}_${jl.key}`];
    if (cell?.assignment_subcontractor_id) return null; // 外注先ジョブは subcontractor 側で処理
    if (cell?.assignment_user_id) return cell.assignment_user_id;
  }
  return null;
}

/**
 * user 型セルに対して、同グループの joblink セルの assignment_subcontractor_id を返す。
 */
function lockedSubcontractorIdForCell(rowId, colKey, colType) {
  if (colType !== 'user') return null;
  const siblings = getSiblingNodes(props.columnConfig, colKey);
  if (!siblings) return null;
  const joblinkLeaves = collectLeaves(siblings).filter((l) => l.type === 'joblink');
  for (const jl of joblinkLeaves) {
    const cell = cellMap.value[`${rowId}_${jl.key}`];
    if (cell?.assignment_subcontractor_id) return cell.assignment_subcontractor_id;
  }
  return null;
}

// 子行を持つ親行（見出し行）の ID 集合
const parentRowIds = computed(() => new Set(props.rows.filter((r) => r.parent_id).map((r) => r.parent_id)));

// ── 行ごとの完了率マップ ─────────────────────────────────────
const rowCompletionMap = computed(() => {
  const completableCols = collectLeaves(props.columnConfig).filter(
    (l) => ['worker', 'schedlink', 'joblink', 'proof_user', 'proof_v2'].includes(l.type)
  );
  if (completableCols.length === 0) return {};
  const map = {};
  for (const row of props.rows) {
    // スキップ（この工程なし）は分母から除く
    const targetCols = completableCols.filter((l) => !isStageSkipped(cellMap.value[`${row.id}_${l.key}`]));
    const total = targetCols.length;
    const done = targetCols.filter((l) => {
      const c = cellMap.value[`${row.id}_${l.key}`];
      if (!c) return false;
      return isStageConfirmed(c, l.type);
    }).length;
    map[row.id] = { done, total };
  }
  return map;
});

// ── 列グループごとの進捗マップ { [groupKey]: { done, total } } ──
const COMPLETABLE_TYPES = ['worker', 'schedlink', 'joblink', 'proof_user', 'proof_v2'];

function getCompletableLeaves(node) {
  const children = node.children ?? [];
  if (children.length === 0) {
    return COMPLETABLE_TYPES.includes(node.type ?? '') ? [node] : [];
  }
  return children.flatMap(c => getCompletableLeaves(c));
}

const groupProgressMap = computed(() => {
  const map = {};
  for (const node of props.columnConfig) {
    const children = node.children ?? [];
    if (children.length === 0) continue; // リーフはスキップ
    const leaves = node.children.flatMap(c => getCompletableLeaves(c));
    if (leaves.length === 0) continue;
    // 見出し用の親行（子行を持つ行）とスキップした工程は数えない
    const dataRows = props.rows.filter(r => !parentRowIds.value.has(r.id));
    const total = leaves.reduce((sum, l) => {
      return sum + dataRows.filter(row => !isStageSkipped(cellMap.value[`${row.id}_${l.key}`])).length;
    }, 0);
    const done  = leaves.reduce((sum, l) => {
      return sum + dataRows.filter(row => {
        const c = cellMap.value[`${row.id}_${l.key}`];
        if (!c || isStageSkipped(c)) return false;
        return isStageConfirmed(c, l.type);
      }).length;
    }, 0);
    map[node.key] = { done, total };
  }
  return map;
});

// ── グループのサマリー文字列（折りたたみ時） ────────────────
function groupSummary(rowId, groupKey) {
  const grpNode = props.columnConfig.find((n) => n.key === groupKey);
  if (!grpNode) return '—';
  const leaves = collectLeavesOfGroup(grpNode);

  // checkboxリーフがあれば「✓N/M」形式
  const checkLeaves = leaves.filter((l) => l.type === 'checkbox');
  if (checkLeaves.length > 0) {
    const done = checkLeaves.filter((l) => cellMap.value[`${rowId}_${l.key}`]?.value_bool).length;
    return `✓ ${done}/${checkLeaves.length}`;
  }

  // それ以外は入力済みリーフ数
  const filled = leaves.filter((l) => {
    const c = cellMap.value[`${rowId}_${l.key}`];
    return c && (c.value_text || c.value_date || c.value_bool != null || c.value_user_id);
  }).length;
  return filled > 0 ? `${filled}/${leaves.length}件` : '—';
}
</script>
