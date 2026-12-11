import axios from 'axios';
import { computed, onScopeDispose, reactive, ref, unref, watch } from 'vue';
import { personalTodoCompletionNotice } from '@/utils/personalTodoRecurrence';
import { route } from 'ziggy-js';
export function usePersonalCalendarState({year,month,ownerKey,enabled,currentDate,viewMode,rangeOverride}) {
const showCompleted=ref(false),page=ref(1),data=ref({items:[],todos:[],todo_total:0,todo_last_page:1}),loading=ref(false),notice=ref(''),error=ref(''),busy=ref(false),editor=ref(null);
const todoOpen = ref(true), mobileOpen = ref(false);
const defaultMonthDisplay = { events: true, todos: true, jobs: false, completedTodos: false };
const monthDisplay = ref({ ...defaultMonthDisplay });
const monthDisplayKey = owner => `personal_month_display_${owner}`;
const readMonthDisplay = (owner) => {
    const defaults = { ...defaultMonthDisplay };
    if (!owner) return defaults;
    try {
        defaults.jobs = localStorage.getItem('personal_month_jobs_' + owner) === '1';
        const saved = JSON.parse(localStorage.getItem(monthDisplayKey(owner)));
        for (const key of Object.keys(defaults)) {
            if (typeof saved?.[key] === 'boolean') defaults[key] = saved[key];
        }
    } catch {}
    return defaults;
};
watch(ownerKey, (owner) => {
    monthDisplay.value = readMonthDisplay(owner);
}, { immediate: true, flush: 'sync' });
function setMonthFilter(key, value) {
    monthDisplay.value[key] = value;
    const owner = unref(ownerKey);
    if (owner) {
        try { localStorage.setItem(monthDisplayKey(owner), JSON.stringify(monthDisplay.value)); } catch {}
    }
}

const range=computed(()=>unref(rangeOverride) ?? ({start:`${unref(year)}-${String(unref(month)).padStart(2,'0')}-01`,end:new Date(unref(year),unref(month),0,12).toLocaleDateString('sv-SE')}));
let sequence=0;
async function load() {
    if (!unref(enabled)) return;
    const seq = ++sequence;
    loading.value = true;
    error.value = '';
    const params = { ...range.value, sidebar: 1, todo_page: page.value, show_completed: showCompleted.value ? 1 : 0 };
    if (unref(viewMode) === 'month') {
        params.month_completed_todos = monthDisplay.value.completedTodos ? 1 : 0;
    }
    try {
        const res = await axios.get(route('personal_calendar.items.index'), { params });
        if (seq === sequence) data.value = res.data;
    } catch (e) {
        if (seq === sequence) error.value = e.response?.data?.message || '個人予定・TODOを読み込めませんでした。';
    } finally {
        if (seq === sequence) loading.value = false;
    }
}
watch([range,enabled,ownerKey,viewMode,showCompleted,() => monthDisplay.value.completedTodos], (current, previous) => {
    sequence++;
    if (previous?.length && current[2] !== previous[2]) {
        data.value = { items: [], todos: [], todo_total: 0, todo_last_page: 1 };
        editor.value = null;
        notice.value = '';
        try { todoOpen.value = localStorage.getItem('personal_calendar_todo_open_' + unref(ownerKey)) !== '0'; }
        catch { todoOpen.value = true; }
    }
    if (!unref(enabled)) {
        data.value = { items: [], todos: [], todo_total: 0, todo_last_page: 1 };
        editor.value = null;
        notice.value = '';
        loading.value = false;
        return;
    }
    page.value = 1;
    load();
}, { immediate: true });
async function changePage(value){page.value=value;await load();}
function create(date='',endDate='',type='event'){editor.value={item:null,date,endDate,type};}
function createTodo(){create('','','todo');}
function edit(item){editor.value={item};}
async function saved(item){notice.value=personalTodoCompletionNotice(item);editor.value=null;await load();}
async function toggle(item){if(busy.value)return;busy.value=true;error.value='';try{const res=await axios.patch(route('personal_calendar.items.complete',{item:item.id}),{version:item.version,completed:!item.completed},{headers:{'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),Accept:'application/json'}});notice.value=personalTodoCompletionNotice(res?.data?.item);await load();}catch(e){error.value=e.response?.data?.message||'完了状態を保存できませんでした。';}finally{busy.value=false;}}

try {todoOpen.value=localStorage.getItem('personal_calendar_todo_open_'+unref(ownerKey))!=='0';}catch{}
watch(todoOpen,value=>{try{localStorage.setItem('personal_calendar_todo_open_'+unref(ownerKey),value?'1':'0');}catch{}});
function openMobile(){mobileOpen.value=!mobileOpen.value;if(mobileOpen.value)todoOpen.value=true;}
onScopeDispose(()=>{sequence++;});
const todoHref=computed(()=>route('personal_todo.index',{date:unref(currentDate)||range.value.start,calendar_view:unref(viewMode)||'month'}));
return reactive({todoHref,monthDisplay,setMonthFilter,showCompleted,page,data,loading,notice,error,busy,editor,range,todoOpen,mobileOpen,load,changePage,create,createTodo,edit,saved,toggle,openMobile});
}
