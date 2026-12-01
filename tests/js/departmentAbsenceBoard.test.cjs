const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),assert=require('node:assert/strict');
const {parse,compileScript}=require('@vue/compiler-sfc'),{build}=require('esbuild');
const {createRenderer,h,nextTick}=require('vue');
const root=path.resolve(__dirname,'../..');
global.window={location:{search:''},setInterval:()=>1,clearInterval(){}};
(async()=>{
 const file=path.join(root,'resources/js/Components/Schedule/DepartmentWorkBoard.vue');
 const source=fs.readFileSync(file,'utf8').replace('</script>','globalThis.__board={people,date,kindName,itemTime,timelineItems,blockStyle,openPersonDetails,selectedPerson,detailsOpen,sortedSelectedItems};\n</script>');
 const script=compileScript(parse(source).descriptor,{id:'department-absence'}).content;
 const out=path.join(fs.mkdtempSync(path.join(os.tmpdir(),'department-absence-')),'board.cjs');
 await build({stdin:{contents:script,resolveDir:root,loader:'js'},outfile:out,bundle:true,platform:'node',format:'cjs',plugins:[{name:'mocks',setup(b){
 b.onResolve({filter:/^vue$/},()=>({path:require.resolve('vue'),external:true}));
 b.onResolve({filter:/^(axios|ziggy-js|@inertiajs\/vue3|@\/.*\.vue|@\/components\/ui\/tooltip)$/},a=>({path:a.path,namespace:'mock'}));
 b.onLoad({filter:/.*/,namespace:'mock'},a=>({loader:'js',contents:a.path==='axios'?'export default {get:async()=>({data:{people:[],date:"2026-12-01"}})};':a.path==='ziggy-js'?'export const route=n=>n;':a.path==='@inertiajs/vue3'?'export const usePage=()=>({props:{auth:{user:{id:1}}}});':a.path.includes('tooltip')?'export const Tooltip={},TooltipContent={},TooltipProvider={},TooltipTrigger={};':'export default {};'}));
 b.onResolve({filter:/^@\//},a=>({path:path.join(root,'resources/js',a.path.slice(2)+'.js')}));
 }}]});
 const Component=require(out).default;Component.render=()=>null;
 const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),insert(){},remove(){},patchProp(){},setText(){},setElementText(){},parentNode(){},nextSibling(){}});
 const app=renderer.createApp({render:()=>h(Component,{initialDate:'2026-12-01'})});app.mount({});await nextTick();await Promise.resolve();await nextTick();
 const s=global.__board; s.date.value='2026-12-01';
 const items=[['有休','00:00','24:00'],['午前休','09:00','12:00'],['午後休','13:00','18:00']].map(([label,from,to],i)=>({id:i+1,source:'absence_plan',kind:'absence_plan',title:label+'（予定）',absence_kind:['paid_leave','half_am','half_pm'][i],starts_at:'2026-12-01 '+from,ends_at:to==='24:00'?'2026-12-02 00:00':'2026-12-01 '+to,_custom_color:'#be185d'}));
 s.people.value=[{id:1,items,results:{}}];s.openPersonDetails(1);assert(s.detailsOpen.value);assert.equal(s.selectedPerson.value.items.length,3);
 assert.equal(s.kindName(items[0]),'休暇・遅刻・早退');assert.equal(s.itemTime(items[0]),'終日');assert.equal(s.itemTime(items[1]),'09:00–12:00');
 const bars=s.timelineItems(s.selectedPerson.value).items;assert.equal(bars.length,3);assert.equal(bars[0].from,0);assert.equal(bars[0].to,1440);assert.equal(s.blockStyle(bars[0]).width,'100%');assert.equal(s.blockStyle(bars[0]).backgroundColor,'#be185d');assert.equal(s.sortedSelectedItems.value[2].title,'午後休（予定）');
 app.unmount();console.log('PASS: actual department Vue, full/half-day bars, colors, labels and detail selection.');
})().catch(e=>{console.error(e);process.exitCode=1});
