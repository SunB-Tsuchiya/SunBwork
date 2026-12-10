const fs=require('fs'),path=require('path'),os=require('os'),assert=require('node:assert/strict');
const {build}=require('esbuild');const {parse,compileScript}=require('@vue/compiler-sfc');
const {createRenderer,createSSRApp,h,reactive,nextTick,computed}=require('vue');const {renderToString}=require('vue/server-renderer');
const root=path.resolve(__dirname,'../..'),out=fs.mkdtempSync(path.join(os.tmpdir(),'personal-month-'));
global.crypto ||= require('node:crypto').webcrypto;
const calls=[];global.__monthAxios={get:async()=>({data:{items:[],todos:[],todo_total:0,todo_last_page:1}}),post:async(...a)=>{calls.push(['post',...a]);return {data:{}};},put:async(...a)=>{calls.push(['put',...a]);return {data:{}};},delete:async(...a)=>{calls.push(['delete',...a]);return {};},patch:async(...a)=>{calls.push(['patch',...a]);return {};}};
global.document={body:{style:{}},activeElement:null,querySelector:()=>({getAttribute:()=> 'csrf-month'}),addEventListener(){},removeEventListener(){}};global.confirm=()=>true;global.localStorage={getItem(){throw Error('disabled');},setItem(){throw Error('disabled');}};
const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),insert(){},remove(){},patchProp(){},setText(){},setElementText(){},parentNode(){},nextSibling(){}});
async function compile(file,behavior=true){const dest=path.join(out,path.basename(file)+behavior+'.cjs');await build({entryPoints:[path.join(root,file)],outfile:dest,bundle:true,platform:'node',format:'cjs',plugins:[{name:'vue',setup(b){
 b.onResolve({filter:/^vue$/},()=>({path:require.resolve('vue'),external:true}));
 b.onResolve({filter:/^(axios|ziggy-js)$/},a=>({path:a.path,namespace:'mock'}));
 b.onResolve({filter:/useJapaneseHolidays$/},()=>({path:'holidays',namespace:'mock'}));
 b.onLoad({filter:/.*/,namespace:'mock'},a=>({loader:'js',contents:a.path==='holidays'?'export const useJapaneseHolidays=()=>({isHoliday:()=>false,holidayName:()=>null,fetchHolidays(){}});':a.path==='axios'?'export default global.__monthAxios;':'export const route=(name,params)=>name+JSON.stringify(params||{});'}));
 b.onResolve({filter:/^@\//},a=>a.path.endsWith('.vue')?{path:a.path,namespace:'shell'}:{path:path.join(root,'resources/js',a.path.slice(2)+(path.extname(a.path)?'':'.js'))});
 b.onResolve({filter:/PersonalCalendarItemModal.vue$/},a=>a.kind==='entry-point'?undefined:({path:a.path,namespace:'shell'}));
 b.onLoad({filter:/.*/,namespace:'shell'},()=>({loader:'js',contents:'export default {render(){return null;}};'}));
 b.onLoad({filter:/\.vue$/},a=>{let source=fs.readFileSync(a.path,'utf8');if(behavior)source=source.replace('</script>',a.path.endsWith('MonthView.vue')?'\nglobal.__monthView={beginRange,finishRange,clickDate,dateKey};\n</script>':a.path.endsWith('PersonalMonthPlanner.vue')?'\nglobal.__planner={showJobs,showCompleted,data,loading,error,monthEvents,clicked,showDay,agendaEvents,monthGrid,setMonthDisplay,addItem};\n</script>':'\nglobal.__item={form,busy,error,errors,save,remove,close,changeType,changeAllDay};\n</script>');const {descriptor}=parse(source,{filename:a.path});return {loader:'js',contents:compileScript(descriptor,{id:'personal-month-test',inlineTemplate:!behavior}).content};});
 }}]});const c=require(dest);if(behavior&&c.default)c.default.render=()=>null;return c.default||c;}
const settle=async()=>{await nextTick();await Promise.resolve();await nextTick();};
(async()=>{
 const yearScroll=await compile('resources/js/Composables/usePersonalYearScroll.js');
 const {addDays,sunday}=await compile('resources/js/Components/Clerk/clerkCalendarDates.js');
 const {YEAR_WEEK_HEIGHT,personalYearWeeks,personalYearRequestStart}=yearScroll;
 const weeks2026=personalYearWeeks(2026),weeks2027=personalYearWeeks(2027);
 assert.ok(weeks2026.length>52);
 assert.equal(weeks2026[0],'2025-11-23');
 assert.equal(weeks2027[0],'2026-11-22');
 assert.equal(addDays(personalYearRequestStart('2026-12-27'),62)>='2027-01-30',true);
 assert.equal([0,1,2].map(shift=>personalYearRequestStart(addDays('1970-01-04',shift*7))).every((value,_,keys)=>value===keys[0]),true);
 assert.equal(personalYearRequestStart('1969-12-28'),'1969-11-30');

 let callback,scroll;
 global.requestAnimationFrame=fn=>{callback=fn;return 1;};
 global.cancelAnimationFrame=()=>{callback=null;};
 const navigation=reactive({request:{date:'2026-12-01'}});
 const seen=[];
 const scrollApp=renderer.createApp({setup(){
     scroll=yearScroll.usePersonalYearScroll(()=>navigation.request,(week,middle)=>seen.push([week,middle]));
     scroll.scroller.value={scrollTop:0};
     return()=>null;
 }});
 scrollApp.mount({});await settle();
 assert.equal(scroll.scroller.value.scrollTop,weeks2026.indexOf(sunday(navigation.request.date))*YEAR_WEEK_HEIGHT);
 scroll.scroller.value.scrollTop=weeks2026.indexOf('2027-01-03')*YEAR_WEEK_HEIGHT+24;
 scroll.onScroll();callback();await settle();
 assert.deepEqual(seen.at(-1),['2027-01-03','2027-01-07']);
 assert.deepEqual(scroll.weeks.value,weeks2027);
 assert.equal(scroll.scroller.value.scrollTop,weeks2027.indexOf('2027-01-03')*YEAR_WEEK_HEIGHT+24);
 scroll.scroller.value.scrollTop=weeks2027.indexOf('2026-12-20')*YEAR_WEEK_HEIGHT+12;
 scroll.onScroll();callback();await settle();
 assert.deepEqual(scroll.weeks.value,weeks2026);
 assert.equal(scroll.scroller.value.scrollTop,weeks2026.indexOf('2026-12-20')*YEAR_WEEK_HEIGHT+12);
 navigation.request={date:'2026-12-01'};await settle();
 assert.equal(scroll.scroller.value.scrollTop,weeks2026.indexOf('2026-11-29')*YEAR_WEEK_HEIGHT);
 scrollApp.unmount();
 const util=await compile('resources/js/utils/personalMonthCalendar.js');
 assert.equal(util.isCalendarJob({_source:'personal-work'}),true);assert.equal(util.isCalendarJob({project_job_assignment_id:22}),true);assert.equal(util.isCalendarJob({_source:'personal',title:'会議'}),false);
 const spans=util.personalMonthEvents([{id:1,title:'期間',item_type:'event',start_date:'2026-10-30',end_date:'2026-11-02',color_key:'blue'},{id:2,title:'未定',item_type:'todo',start_date:null}], '2026-11-01','2026-11-30');assert.equal(spans.length,2);assert.equal(spans[0].starts_at,'2026-11-01T00:00:00');assert.equal(spans[1]._personal_item.id,1);
 const meeting={id:25,title:'会議',starts_at:'2026-11-06T15:00:00Z',ends_at:'2026-11-09 00:00:00'};
 const datesByEvent=util.eventsByCalendarDate([meeting], '2026-11-01', '2026-11-30');
 assert.deepEqual([...datesByEvent.keys()], ['2026-11-07','2026-11-08']);
 assert.equal(util.calendarAgendaTime(meeting,'2026-11-07'),'00:00');
 assert.equal(util.calendarAgendaTime(meeting,'2026-11-08'),'継続');
 assert.deepEqual(util.calendarMonthTiming(meeting, '2026-11-07'), { label: '00:00', detail: '11/7 00:00〜11/9 00:00' });
 assert.deepEqual(util.calendarMonthTiming({_is_diary:true,starts_at:'2026-11-07T08:00:00'}, '2026-11-07'), { label: '', detail: '' });
 const items = util.personalMonthEvents([
     {id:3,title:'提出',item_type:'todo',start_date:'2026-11-07',start_time:'17:30',all_day:false},
     {id:4,title:'買い物',item_type:'todo',start_date:'2026-11-07',all_day:true},
     {id:5,title:'メモ',item_type:'memo',start_date:'2026-11-07',all_day:true},
     {id:6,title:'外出',item_type:'event',start_date:'2026-11-07',start_time:'09:15',end_time:'10:45'},
     {id:7,title:'休み',item_type:'event',start_date:'2026-11-07',all_day:true},
 ], '2026-11-07','2026-11-07');
 assert.deepEqual(items.map(event => util.calendarMonthTiming(event, '2026-11-07')), [
     {label:'17:30締切',detail:'17:30締切'}, {label:'',detail:''}, {label:'',detail:''},
     {label:'09:15',detail:'09:15〜10:45'}, {label:'終日',detail:'終日'},
 ]);
 const grid=await compile('resources/js/Components/Schedule/MonthView.vue');const ranges=[],dates=[];
 let gridApp=renderer.createApp({render:()=>h(grid,{year:2026,month:11,selectableRange:true,onRangeSelect:r=>ranges.push(r),onDateClick:d=>dates.push(d)})});gridApp.mount({});
 const g=global.__monthView;g.beginRange(new Date(2026,10,20),{button:0,pointerType:'mouse',preventDefault(){}});g.finishRange(new Date(2026,10,18));assert.deepEqual(ranges,[{start:'2026-11-18',end:'2026-11-20'}]);g.clickDate(new Date(2026,10,18));assert.deepEqual(dates,[]);g.clickDate(new Date(2026,10,16));assert.deepEqual(dates,['2026-11-16']);gridApp.unmount();
 gridApp=renderer.createApp({render:()=>h(grid,{year:2026,month:11,onRangeSelect:r=>ranges.push(r)})});gridApp.mount({});global.__monthView.beginRange(new Date(2026,10,1),{button:0,pointerType:'mouse',preventDefault(){throw Error('must not intercept');}});global.__monthView.finishRange(new Date(2026,10,3));assert.equal(ranges.length,1);gridApp.unmount();
 const visibleGrid=await compile('resources/js/Components/Schedule/MonthView.vue',false);
 const annualGrid=await renderToString(createSSRApp(visibleGrid,{
     year:2027,month:1,weekStarts:['2026-12-27'],weekHeight:YEAR_WEEK_HEIGHT,expanded:true,
     eventsByDate:new Map([['2027-01-01',[{id:5,title:'自分の予定',_custom_color:'#15803d'}]]]),
 }));
 function cellBefore(dayLabel) {
     const index=annualGrid.indexOf(`aria-label="${dayLabel}の予定を表示"`);
     assert.notEqual(index,-1);
     return annualGrid.slice(annualGrid.lastIndexOf('<div', index),index);
 }
 assert.match(cellBefore('2026-12-27'),/bg-red-50/);
 assert.match(cellBefore('2026-12-28'),/bg-white/);
 assert.match(cellBefore('2027-01-02'),/bg-blue-50/);
 assert.match(cellBefore('2027-01-01 元日'),/bg-red-50/);
 assert.match(annualGrid,/title="元日">元日/);
 assert.match(annualGrid,/background-color:#15803d/);
 const modal=await compile('resources/js/Components/Calendar/PersonalCalendarItemModal.vue');const emitted=[];
 let app=renderer.createApp({render:()=>h(modal,{type:'todo',onSaved:()=>emitted.push('saved'),onClose:()=>emitted.push('close')})});app.mount({});await settle();let state=global.__item;state.form.title='保持するTODO';assert.equal(state.form.start_date,'');
 let finish;global.__monthAxios.post=(...a)=>{calls.push(['post',...a]);return new Promise(resolve=>finish=resolve);};const pending=state.save();await state.save();assert.equal(calls.length,1);assert.equal(calls[0][1],'personal_calendar.items.store{}');assert.equal(calls[0][2].start_date,null);assert.match(calls[0][2].request_key,/^[0-9a-f-]{36}$/);assert.equal(calls[0][3].headers['X-CSRF-TOKEN'],'csrf-month');finish({});await pending;assert.deepEqual(emitted,['saved']);app.unmount();
 app=renderer.createApp({render:()=>h(modal,{date:'2026-11-16'})});app.mount({});await settle();state=global.__item;state.form.title='通信失敗の入力';global.__monthAxios.post=async()=>{throw Error('network');};await state.save();assert.equal(state.form.title,'通信失敗の入力');assert.ok(state.error.value);state.form.title='違う内容';const n=calls.length;await state.save();assert.equal(calls.length,n);assert.ok(state.error.value.includes('前回の保存結果が不明'));app.unmount();
 app=renderer.createApp({render:()=>h(modal,{item:{id:1,version:3,item_type:'todo',title:'元のTODO',all_day:true}})});app.mount({});await settle();state=global.__item;state.form.title='古い画面の入力';global.__monthAxios.put=async()=>{throw {response:{status:409,data:{message:'競合'}}};};await state.save();assert.equal(state.form.title,'古い画面の入力');assert.equal(state.error.value,'競合');global.confirm=()=>false;const before=calls.length;await state.remove();assert.equal(calls.length,before);global.confirm=()=>true;app.unmount();
 const factory=await compile('resources/js/Composables/usePersonalCalendarState.js');
 const planner=await compile('resources/js/Components/Calendar/PersonalMonthPlanner.vue');
 const source=reactive({year:2026,month:11,enabled:true,ownerKey:'1:1',view:'month'});let shared;
 global.__monthAxios.get=async()=>({data:{items:[],todos:[{id:7,title:'期限未定',item_type:'todo',start_date:null}],todo_total:1,todo_last_page:1}});
 const wrapper={setup(){shared=factory.usePersonalCalendarState({year:computed(()=>source.year),month:computed(()=>source.month),enabled:computed(()=>source.enabled),ownerKey:computed(()=>source.ownerKey)});return()=>source.view==='month'?h(planner,{year:source.year,month:source.month,state:shared,events:[{id:1,_source:'personal-work'},{id:2,project_job_assignment_id:2},{id:3,title:'会議'}]}):h('div');}};
 app=renderer.createApp(wrapper);app.mount({});await settle();let p=global.__planner;assert.equal(shared.showJobs,false);assert.equal(p.monthEvents.value.length,1);shared.showJobs=true;assert.equal(p.monthEvents.value.length,3);assert.equal(shared.data.todos[0].id,7);p.clicked({_personal_item:{id:7}});assert.equal(shared.editor.item.id,7);await shared.saved();assert.equal(shared.editor,null);
 shared.createTodo();assert.equal(shared.editor.type,'todo');const sharedData=shared.data;source.view='week';await settle();assert.equal(shared.data,sharedData);assert.equal(shared.editor.type,'todo');source.view='day';await settle();assert.equal(shared.data,sharedData);source.view='month';await settle();assert.equal(shared.data,sharedData);shared.editor=null;shared.todoOpen=false;shared.openMobile();assert.equal(shared.mobileOpen,true);assert.equal(shared.todoOpen,true);
 let resolveOld;global.__monthAxios.get=()=>new Promise(resolve=>resolveOld=resolve);const old=shared.load();global.__monthAxios.get=async()=>({data:{items:[],todos:[],todo_total:9,todo_last_page:1}});source.month=12;await settle();resolveOld({data:{items:[],todos:[],todo_total:99,todo_last_page:1}});await old;assert.equal(shared.data.todo_total,9);global.__monthAxios.get=()=>new Promise(resolve=>resolveOld=resolve);const disabledLoad=shared.load();source.enabled=false;await settle();resolveOld({data:{items:[],todos:[],todo_total:99,todo_last_page:1}});await disabledLoad;assert.equal(shared.data.todo_total,0);app.unmount();
 const cache=new Map();global.localStorage={getItem:key=>cache.get(key)??null,setItem:(key,value)=>cache.set(key,value)};
 let ownerState, enabledRequests=0;global.__monthAxios.get=async()=>{enabledRequests++;return {data:{items:[],todos:[],todo_total:0,todo_last_page:1}};};
 const owner={setup(){ownerState=factory.usePersonalCalendarState({year:computed(()=>2026),month:computed(()=>11),enabled:computed(()=>true),ownerKey:computed(()=>'2:1')});return()=>null;}};
 app=renderer.createApp(owner);app.mount({});await settle();ownerState.todoOpen=false;await settle();assert.equal(cache.get('personal_calendar_todo_open_2:1'),'0');app.unmount();app=renderer.createApp(owner);app.mount({});await settle();assert.equal(ownerState.todoOpen,false);app.unmount();
 const agendaSource=reactive({ownerKey:'2:1'});
 const agendaProps={year:2026,month:11,events:[meeting],state:ownerState};
 const plannerView=()=>h(planner,{...agendaProps,ownerKey:agendaSource.ownerKey});
 app=renderer.createApp({render:plannerView});app.mount({});await settle();
 p=global.__planner;
 await p.showDay('2026-11-07');
 assert.equal(p.agendaEvents.value[0].event.id,25);
 p.setMonthDisplay(meeting,false);
 assert.deepEqual(p.monthGrid.value.get('2026-11-07'),[]);
 assert.equal(p.monthGrid.value.get('2026-11-08').length,1);
 assert.equal(p.agendaEvents.value.length,1);
 p.addItem('memo');assert.equal(ownerState.editor.type,'memo');assert.equal(ownerState.editor.date,'2026-11-07');
 app.unmount();
 app=renderer.createApp({render:plannerView});app.mount({});await settle();
 p=global.__planner;
 assert.deepEqual(p.monthGrid.value.get('2026-11-07'),[]);
 agendaSource.ownerKey='3:1';await settle();
 assert.equal(p.monthGrid.value.get('2026-11-07').length,1);
 agendaSource.ownerKey='2:1';await settle();
 await p.showDay('2026-11-07');
 p.setMonthDisplay(meeting,true);
 assert.equal(p.monthGrid.value.get('2026-11-07').length,1);
 app.unmount();
 const countBefore=enabledRequests;app=renderer.createApp({setup(){factory.usePersonalCalendarState({year:computed(()=>2026),month:computed(()=>11),enabled:computed(()=>false),ownerKey:computed(()=>'3:1')});return()=>null;}});app.mount({});await settle();assert.equal(enabledRequests,countBefore,'disabled user must not call pilot API');app.unmount();
 const actual=await compile('resources/js/Components/Calendar/PersonalCalendarItemModal.vue',false);const ctx={};await renderToString(createSSRApp(actual,{item:{id:1,title:'<script>test</script>',note:'<b>秘密</b>',item_type:'todo',all_day:true}}),ctx);assert.ok(ctx.teleports.body.includes('&lt;script&gt;test&lt;/script&gt;'));assert.ok(ctx.teleports.body.includes('&lt;b&gt;秘密&lt;/b&gt;'));
 console.log('Persistent TODO sidebar, per-owner toggle, mobile open, disabled API guard and view-switch state passed. Personal month Vue: job filter, spans, private draft, CSRF, retry safety, conflicts, double-submit, list/calendar identity, stale loads and escaped text passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
