const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),assert=require('node:assert/strict');
const {parse,compileScript}=require('@vue/compiler-sfc'),{build}=require('esbuild');
const {createRenderer,h,nextTick}=require('vue');
const root=path.resolve(__dirname,'../..'),out=fs.mkdtempSync(path.join(os.tmpdir(),'iruka-refresh-'));
const settle=async()=>{await nextTick();await Promise.resolve();await nextTick();};
async function component(name){
 const file=path.join(root,'resources/js/Components/Iruka',name+'.vue');
 const source=fs.readFileSync(file,'utf8').replace('</script>','global.__iruka={currentStatus,currentComment,planned};\n</script>');
 const script=compileScript(parse(source).descriptor,{id:name}).content, dest=path.join(out,name+'.cjs');
 await build({stdin:{contents:script,resolveDir:path.dirname(file),loader:'js'},outfile:dest,bundle:true,platform:'node',format:'cjs',plugins:[{name:'mock',setup(b){
 b.onResolve({filter:/^vue$/},()=>({path:require.resolve('vue'),external:true}));
 b.onResolve({filter:/\.vue$|^@\/Composables\/useToasts$/},a=>({path:a.path,namespace:'mock'}));
 b.onLoad({filter:/.*/,namespace:'mock'},a=>({loader:'js',contents:a.path.includes('useToasts')?'export default()=>({showToast(){}});':'export default {};'}));
 b.onResolve({filter:/^@\//},a=>({path:path.join(root,'resources/js',a.path.slice(2)+'.js')}));
 }}]});const c=require(dest).default;c.render=()=>null;return c;
}
(async()=>{
 for(const name of ['IrukaStatusBadge','IrukaMobileStatusButton']){
  const timers=new Map(),win=new Map(),doc=new Map();let calls=0,status='meeting';
  global.document={visibilityState:'visible',addEventListener:(n,f)=>doc.set(n,f),removeEventListener:(n,f)=>{if(doc.get(n)===f)doc.delete(n)}};
  global.window={setInterval:(f,ms)=>{assert.equal(ms,30000);timers.set(1,f);return 1},clearInterval:id=>timers.delete(id),addEventListener:(n,f)=>win.set(n,f),removeEventListener:(n,f)=>{if(win.get(n)===f)win.delete(n)},axios:{get:async url=>{if(url==='/presence'){calls++;return{data:[{id:1,status,comment:'保持するコメント',status_source:'calendar'}]}}return{data:[]}}}};
  const c=await component(name),renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),insert(){},remove(){},patchProp(){},setText(){},setElementText(){},parentNode(){},nextSibling(){}});
  const app=renderer.createApp({render:()=>h(c)});app.provide('authUser',{id:1,name:'合成利用者'});app.mount({});await settle();
  const state=global.__iruka;assert.equal(state.currentStatus.value,'meeting');assert.equal(timers.size,1);
  const tick=timers.get(1);status='present';await tick();await settle();assert.equal(state.currentStatus.value,'present');assert.equal(state.currentComment.value,'保持するコメント');
  const before=calls;document.visibilityState='hidden';await tick();assert.equal(calls,before);
  document.visibilityState='visible';status='out';doc.get('visibilitychange')();await settle();assert.equal(state.currentStatus.value,'out');
  status='present';win.get('focus')();await settle();assert.equal(state.currentStatus.value,'present');
  status='paid_leave';window.axios.get=async()=>({data:[{id:1,status,comment:'保持するコメント',status_source:'absence_plan'}]});await tick();await settle();assert(state.planned.value);assert.equal(state.currentStatus.value,'paid_leave');
  app.unmount();assert.equal(timers.size,0);assert.equal(win.size,0);assert.equal(doc.size,0);await tick();
 }
 console.log('PASS: actual desktop/mobile badge polling, meeting return, focus/visibility refresh, absence overlay and cleanup.');
})().catch(e=>{console.error(e);process.exitCode=1});
