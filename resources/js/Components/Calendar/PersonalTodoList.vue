<script setup>
import { Link } from '@inertiajs/vue3';
import { toRefs } from 'vue';
import { personalItemTypes } from '@/utils/personalMonthCalendar';
const props=defineProps({state:{type:Object,required:true}});
const {todoOpen,showCompleted,page,data,loading,error,busy,notice}=toRefs(props.state);
</script>
<template>
<section class="rounded border border-gray-200 bg-white p-2">
    <button type="button" class="flex w-full items-center justify-between gap-1 text-left text-xs font-semibold text-gray-800" :aria-expanded="todoOpen" @click="todoOpen=!todoOpen"><span>TODO・締切（{{ data.todo_total }}）</span><span aria-hidden="true">{{ todoOpen?'−':'＋' }}</span></button>
    <div v-show="todoOpen" class="mt-3">
        <div class="flex items-center justify-between gap-1 text-xs"><label class="flex items-center gap-1"><input v-model="showCompleted" type="checkbox" />完了したTODO・締切も表示</label><button type="button" :disabled="busy" class="text-blue-700 underline disabled:opacity-50" @click="state.createTodo">追加</button></div>
        <p class="mt-2 text-[11px] text-gray-500">{{ data.settings?.sidebar_view==='all' ? 'すべての未完了を表示。' : '今日やる・期限が近い項目を表示。期限未定は専用ページで確認できます。' }}</p><p v-if="data.todo_total>data.todos.length" class="mt-1 text-[11px] text-gray-500">全{{data.todo_total}}件中{{data.todos.length}}件</p>
        <p v-if="notice" role="status" class="mt-2 break-words text-xs text-blue-800">{{notice}}</p>
        <p v-if="loading" class="mt-2 text-xs text-gray-500">読み込み中…</p>
        <p v-if="error" role="alert" class="mt-2 break-words text-xs text-red-700">{{ error }} <button type="button" class="underline" @click="state.load">再読込</button></p>
        <p v-if="!data.todos.length && !loading" class="mt-3 text-xs text-gray-500">該当するTODOはありません。</p>
        <ul class="mt-2 divide-y">
            <li v-for="item in data.todos" :key="item.id" class="space-y-1 py-2">
                <button type="button" :disabled="busy"
                    class="flex w-full cursor-pointer items-start gap-2 rounded px-1.5 py-1.5 text-left hover:bg-blue-50 focus-visible:bg-blue-50 focus-visible:outline-2 focus-visible:outline-blue-600 disabled:opacity-50"
                    :aria-label="'詳細を開く：'+item.title" @click="state.edit(item)">
                    <span class="min-w-0 flex-1">
                        <span class="block break-words text-xs leading-relaxed" :class="item.completed?'text-gray-500 line-through':''">{{ item.title }}</span>
                        <span class="mt-1 block text-[11px]" :class="item.overdue?'font-semibold text-red-700':'text-gray-500'">{{ personalItemTypes[item.item_type] }}・{{ item.start_date || '期限未定' }} {{ item.start_time || '' }}{{ item.overdue?'（期限超過）':'' }}{{ item.repeat_label?'・'+item.repeat_label:'' }}</span>
                    </span>
                    <span class="shrink-0 whitespace-nowrap text-xs font-medium text-blue-700" aria-hidden="true">詳細 ›</span>
                </button>
                <button type="button" :disabled="busy"
                    class="ml-1.5 whitespace-nowrap rounded border border-gray-300 px-2 py-1.5 text-xs font-medium text-gray-800 hover:border-blue-400 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-blue-600 disabled:opacity-50"
                    :aria-label="(item.completed?'未完了に戻す':'完了にする')+'：'+item.title" @click="state.toggle(item)">
                    {{ item.completed ? '未完了に戻す' : '完了にする' }}
                </button>
            </li>
        </ul>
        <div v-if="data.todo_last_page>1" class="mt-2 flex justify-between text-xs"><button type="button" :disabled="page<=1 || loading" class="text-blue-700 disabled:text-gray-400" @click="state.changePage(page-1)">前へ</button><span>{{ page }} / {{ data.todo_last_page }}</span><button type="button" :disabled="page>=data.todo_last_page || loading" class="text-blue-700 disabled:text-gray-400" @click="state.changePage(page+1)">次へ</button></div>
        <Link :href="state.todoHref" class="mt-3 block rounded border border-blue-200 px-2 py-2 text-center text-xs text-blue-700 hover:bg-blue-50">TODOを開く・整理する</Link>
    </div>
</section>
</template>
