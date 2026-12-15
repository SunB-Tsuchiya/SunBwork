<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import SchoolOutingReportSheet from '@/Components/MGinbon/SchoolOutingReportSheet.vue';

const props = defineProps({
  project: { type: Object, required: true },
  units: { type: Array, default: () => [] },
  actorOptions: { type: Object, default: () => ({ users: [], subcontractors: [] }) },
  projectLinked: { type: Boolean, default: false },
  // 上部ツールバーのレコード移動と共有する位置（0 始まり）
  currentIndex: { type: Number, default: 0 },
});
const emit = defineEmits(['update:currentIndex']);

const records = computed(() => props.units.flatMap((unit) => unit.items.map((item) => ({ unit, item }))));
const selected = ref([]);
const includeProgress = ref(false);
const subjectMode = ref('all');
const answerSelections = reactive({});
const subjectOrder = ['japanese', 'math', 'social', 'science'];
watch(records, (rows) => {
  selected.value = rows.map(({ item }) => item.id);
  rows.forEach(({ item }) => {
    if (!(item.id in answerSelections)) answerSelections[item.id] = '';
  });
}, { immediate: true });
const selectedRecords = computed(() => records.value.filter(({ item }) => selected.value.includes(item.id)));
const expandSheets = (rows) => rows.flatMap((record) => subjectMode.value === 'single'
  ? subjectOrder.map((subjectCode) => ({ ...record, subjectCode }))
  : [{ ...record, subjectCode: null }]);
// 1枚1媒体の帳票なので、既定は1件ずつ表示（全件だと数百枚を一度に描画して重い）
const viewMode = ref('single');
const currentIndex = computed({
  get: () => Math.min(props.currentIndex, Math.max(records.value.length - 1, 0)),
  set: (value) => emit('update:currentIndex', value),
});
const printing = ref(false);
const preparingPrint = ref(false);
const screenSheets = computed(() => expandSheets(viewMode.value === 'single'
  ? records.value.slice(currentIndex.value, currentIndex.value + 1)
  : records.value));
const moveRecord = (offset) => {
  currentIndex.value = Math.min(Math.max(currentIndex.value + offset, 0), Math.max(records.value.length - 1, 0));
};
const printSheets = computed(() => expandSheets(selectedRecords.value));
const printSheetCount = computed(() => selected.value.length * (subjectMode.value === 'single' ? subjectOrder.length : 1));
const toggle = (id, checked) => {
  selected.value = checked ? [...new Set([...selected.value, id])] : selected.value.filter((value) => value !== id);
};
function dateSaved(item, payload) {
  item.updated_at = payload.updated_at;
  item.subjects.filter((subject) => payload.subjectIds.includes(subject.id)).forEach((subject) => {
    subject.dates ||= {};
    subject.dates[payload.code] = payload.date;
  });
}
function actorSaved(item, payload) {
  item.updated_at = payload.updated_at;
  item.subjects.filter((subject) => payload.subjectIds.includes(subject.id)).forEach((subject) => {
    const stage = subject.stages?.find((row) => row.code === payload.code);
    if (stage) Object.assign(stage, {
      actor: payload.actor,
      target: payload.target,
      assignment_id: payload.assignment_id,
      status: payload.status,
      planned: payload.planned,
    });
  });
}
function clearPrintMode() { document.body.classList.remove('mginbon-school-outing-printing'); printing.value = false; }
async function printSelected() {
  if (!selected.value.length || preparingPrint.value) return;
  // 印刷用の帳票は押した時だけ描画する（常時描画すると全件分の DOM で画面もプレビューも重くなる）
  preparingPrint.value = true;
  await nextTick();
  await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  printing.value = true;
  await nextTick();
  document.body.classList.add('mginbon-school-outing-printing');
  window.addEventListener('afterprint', clearPrintMode, { once: true });
  preparingPrint.value = false;
  window.print();
}
onBeforeUnmount(clearPrintMode);
</script>

<template>
  <section class="school-outing-layout">
    <Teleport defer to="#mginbon-report-controls">
      <div class="flex w-full items-center gap-3 px-3 py-1.5 text-xs">
        <b>出稿表</b><span>選択 {{ selected.length }} / {{ records.length }}媒体（{{ printSheetCount }}枚）</span>
        <label class="flex items-center gap-1"><input v-model="includeProgress" type="radio" :value="false" />空欄で印刷</label>
        <label class="flex items-center gap-1"><input v-model="includeProgress" type="radio" :value="true" />現在値を反映</label>
        <span class="ml-2 flex overflow-hidden border border-gray-500">
          <button type="button" class="px-3 py-1" :class="subjectMode === 'all' ? 'bg-gray-700 text-white' : 'bg-white'" @click="subjectMode = 'all'">全教科</button>
          <button type="button" class="border-l border-gray-500 px-3 py-1" :class="subjectMode === 'single' ? 'bg-gray-700 text-white' : 'bg-white'" @click="subjectMode = 'single'">単教科</button>
        </span>
        <span class="ml-2 flex overflow-hidden border border-gray-500">
          <button type="button" class="px-3 py-1" :class="viewMode === 'single' ? 'bg-gray-700 text-white' : 'bg-white'" @click="viewMode = 'single'">1件ずつ</button>
          <button type="button" class="border-l border-gray-500 px-3 py-1" :class="viewMode === 'all' ? 'bg-gray-700 text-white' : 'bg-white'" @click="viewMode = 'all'">全件表示</button>
        </span>
        <span v-if="viewMode === 'single'" class="flex items-center gap-1">
          <button type="button" class="border border-gray-500 bg-white px-2 py-1 disabled:text-gray-300" :disabled="currentIndex <= 0" @click="moveRecord(-1)">‹ 前へ</button>
          <span>{{ records.length ? currentIndex + 1 : 0 }} / {{ records.length }}</span>
          <button type="button" class="border border-gray-500 bg-white px-2 py-1 disabled:text-gray-300" :disabled="currentIndex >= records.length - 1" @click="moveRecord(1)">次へ ›</button>
        </span>
        <button type="button" class="border border-gray-500 bg-white px-3 py-1" @click="selected = records.map(({ item }) => item.id)">すべて選択</button>
        <button type="button" class="border border-gray-500 bg-white px-3 py-1" @click="selected = []">解除</button>
        <button type="button" :disabled="!selected.length || preparingPrint" class="ml-auto bg-gray-800 px-4 py-1.5 font-semibold text-white disabled:opacity-40" @click="printSelected">{{ preparingPrint ? '印刷を準備中…' : '選択した出稿表を印刷・PDF' }}</button>
      </div>
    </Teleport>

    <div v-if="preparingPrint" class="no-print fixed inset-0 z-[100] flex items-center justify-center bg-white/60" role="status">
      <div class="flex items-center gap-3 rounded border border-gray-400 bg-white px-5 py-3 text-sm shadow">
        <svg class="h-5 w-5 animate-spin text-gray-700" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        印刷用に {{ printSheetCount }} 枚を準備しています…
      </div>
    </div>

    <div class="screen-outing space-y-4">
      <SchoolOutingReportSheet
        v-for="{ unit, item, subjectCode } in screenSheets"
        :key="`${item.id}-${subjectCode || 'all'}`"
        :project="project"
        :unit="unit"
        :item="item"
        :include-progress="includeProgress"
        :focus-subject="subjectCode"
        :answer-presence="answerSelections[item.id]"
        answer-selectable
        date-editable
        actor-editable
        :actor-options="actorOptions"
        :project-linked="projectLinked"
        selectable
        :selected="selected.includes(item.id)"
        @toggle="toggle(item.id, $event)"
        @update:answer-presence="answerSelections[item.id] = $event"
        @date-saved="dateSaved(item, $event)"
        @actor-saved="actorSaved(item, $event)"
      />
    </div>

    <div v-if="printing" class="print-outing">
      <SchoolOutingReportSheet
        v-for="{ unit, item, subjectCode } in printSheets"
        :key="`${item.id}-${subjectCode || 'all'}`"
        :project="project"
        :unit="unit"
        :item="item"
        :include-progress="includeProgress"
        :focus-subject="subjectCode"
        :answer-presence="answerSelections[item.id]"
        :actor-options="actorOptions"
        :project-linked="projectLinked"
      />
    </div>
  </section>
</template>

<style scoped>
.screen-outing { width: 210mm; }
.print-outing { display: none; }
@media print {
  .screen-outing { display: none !important; }
  .print-outing { display: block !important; }
}
</style>

<style>
@media print {
  body.mginbon-school-outing-printing { margin: 0 !important; background: white !important; }
  body.mginbon-school-outing-printing .no-print { display: none !important; }
  body.mginbon-school-outing-printing .mginbon-ledger-root { min-height: 0 !important; padding: 0 !important; background: white !important; }
  body.mginbon-school-outing-printing .mginbon-ledger-root > .space-y-3 > :not(.school-outing-layout) { display: none !important; }
  /* .space-y-3 が非表示の操作バー分の上余白(約3mm)を付けると A4 を超えて白紙ページになるため 0 にする */
  body.mginbon-school-outing-printing .mginbon-ledger-root .school-outing-layout { margin: 0 !important; }
  body.mginbon-school-outing-printing .mginbon-ledger-root > :not(.space-y-3) { display: none !important; }
  @page { size: A4 portrait; margin: 0; }
}
</style>
