<?php
namespace App\Services;
use App\Models\PersonalCalendarItem;
use App\Models\User;
use App\Support\CalendarColors;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PersonalMonthCalendar
{
    public function available(?User $user, ?int $context = null): bool
    {
        return $user
            && (int) $user->getKey() > 0
            && ! $user->is_ghost
            && (int) $user->company_id > 0
            && ($context === null || $context === (int) $user->company_id);
    }
    public function authorize(User $user, ?int $context): void { abort_unless($this->available($user,$context),403); }
    private function owned(User $user): Builder { return PersonalCalendarItem::forOwner($user); }
    private function validate(array $input): array {
        $d=Validator::make($input,[
            'item_type'=>['required','in:event,memo,deadline,todo'],'title'=>['required','string','max:255'],
            'note'=>['nullable','string','max:2000'],'start_date'=>['nullable','date_format:Y-m-d','required_unless:item_type,todo'],
            'end_date'=>['nullable','date_format:Y-m-d','after_or_equal:start_date'],
            'start_time'=>['nullable','date_format:H:i'],'end_time'=>['nullable','date_format:H:i'],
            'todo_list_id'=>['sometimes','nullable','integer','min:1'],'is_important'=>['sometimes','boolean'],'focus_date'=>['sometimes','nullable','date_format:Y-m-d'],
            'repeat_rule'=>['sometimes','nullable','array:frequency,until_date','required_array_keys:frequency'],'repeat_rule.frequency'=>['required_with:repeat_rule',Rule::in(array_keys(PersonalTodoRecurrence::LABELS))],'repeat_rule.until_date'=>['nullable','date_format:Y-m-d'],
            'steps'=>['sometimes','array','list','max:50'],'steps.*'=>['array:id,title,completed'],'steps.*.id'=>['required','uuid','distinct'],'steps.*.title'=>['required','string','max:255'],'steps.*.completed'=>['required','boolean'],
            'all_day'=>['required','boolean'],'color_key'=>['required',Rule::in(CalendarColors::KEYS)],
        ])->validate();
        $d=array_replace(['note'=>null,'start_date'=>null,'end_date'=>null,'start_time'=>null,'end_time'=>null],$d);
        $d['title']=trim(preg_replace('/[\s\x{3000}]+/u',' ',$d['title'])); if($d['title']==='') throw ValidationException::withMessages(['title'=>'名前を入力してください。']);
        if ($d['item_type'] === 'memo' && (! $d['all_day'] || $d['start_time'] || $d['end_date'] || $d['end_time'])) {
            throw ValidationException::withMessages(['start_date' => '日付メモは日付のみ指定できます。']);
        }
        if($d['item_type']!=='event' && ($d['end_date'] || $d['end_time'])) throw ValidationException::withMessages(['end_date'=>'TODO・締め切りには終了日を指定できません。']);
        if(!$d['start_date'] && ($d['start_time'] || !$d['all_day'])) throw ValidationException::withMessages(['start_date'=>'時刻を指定する場合は日付も指定してください。']);
        if($d['all_day'] && ($d['start_time'] || $d['end_time'])) throw ValidationException::withMessages(['start_time'=>'終日の場合は時刻を空にしてください。']);
        if(!$d['all_day'] && !$d['start_time']) throw ValidationException::withMessages(['start_time'=>'時刻を入力してください。']);
        if($d['end_date'] && Carbon::parse($d['start_date'])->diffInDays(Carbon::parse($d['end_date']))>365) throw ValidationException::withMessages(['end_date'=>'期間は366日以内で指定してください。']);
        if($d['item_type']==='event' && !$d['all_day']) {
            if(!$d['end_time']) throw ValidationException::withMessages(['end_time'=>'終了時刻を入力してください。']);
            if(($d['end_date'] ?: $d['start_date']).' '.$d['end_time'] <= $d['start_date'].' '.$d['start_time']) throw ValidationException::withMessages(['end_time'=>'終了は開始より後にしてください。']);
        }
        $d['all_day']=(bool)$d['all_day'];
        if(array_key_exists('is_important',$d))$d['is_important']=(bool)$d['is_important'];
        if(isset($d['steps'])) foreach($d['steps'] as &$step){$step['title']=trim(preg_replace('/[\s\x{3000}]+/u',' ',$step['title']));if($step['title']==='')throw ValidationException::withMessages(['steps'=>'チェック項目の名前を入力してください。']);$step['completed']=(bool)$step['completed'];} unset($step);
        ksort($d); return $d;
    }
    private function checkMetadata(User $user,array $data,?PersonalCalendarItem $existing=null):void {
        $type=$data['item_type'] ?? $existing?->item_type;
        $listId=$data['todo_list_id'] ?? (array_key_exists('todo_list_id',$data)?null:$existing?->todo_list_id);
        if(in_array($type,['event','memo'],true) && ($listId || (array_key_exists('is_important',$data)?$data['is_important']:$existing?->is_important) || (array_key_exists('focus_date',$data)?$data['focus_date']:$existing?->focus_date) || (array_key_exists('steps',$data)?$data['steps']:$existing?->steps)))throw ValidationException::withMessages(['item_type'=>'TODOの整理情報があります。TODO画面で解除してから種類を変更してください。']);
        if($listId){
            $list=\App\Models\PersonalTodoList::forOwner($user)->whereKey($listId)->lockForUpdate()->first();
            if(!$list || ($list->archived_at && (int)$existing?->todo_list_id !== (int)$listId))throw ValidationException::withMessages(['todo_list_id'=>'本人の有効なリストを選択してください。']);
        }
    }
    public function row(PersonalCalendarItem $item): array {
        $row=$item->only(['id','item_type','title','note','all_day','color_key','version']);
        foreach(['start_date','end_date'] as $key) $row[$key]=$item->$key?->format('Y-m-d');
        foreach(['start_time','end_time'] as $key) $row[$key]=$item->$key ? substr($item->$key,0,5) : null;
        $row['completed']=(bool)$item->completed_at;
        $rule=$item->repeat_rule;$row['repeat_rule']=$rule?['frequency'=>$rule['frequency'],'until_date'=>$rule['until_date']??null]:null;
        $row['repeat_label']=$rule?(PersonalTodoRecurrence::LABELS[$rule['frequency']]??'繰り返し'):null;
        $row['repeat_has_next']=$item->repeat_next_version!==null;
        $row['todo_list_id']=$item->todo_list_id ? (int)$item->todo_list_id : null;
        $row['is_important']=(bool)$item->is_important;$row['focus_date']=$item->focus_date?->format('Y-m-d');$row['is_my_day']=$row['focus_date']===Carbon::now('Asia/Tokyo')->toDateString();
        $row['steps']=$item->steps??[];$row['steps_done']=count(array_filter($row['steps'],fn($s)=>$s['completed']));
        $deadline=$row['start_date'] ? Carbon::parse($row['start_date'].' '.($row['start_time'] ?: '23:59:59'),'Asia/Tokyo') : null;
        $row['overdue']=!$row['completed'] && in_array($item->item_type,['deadline','todo'],true) && $deadline && $deadline->lt(Carbon::now('Asia/Tokyo'));
        return $row;
    }
    public function index(User $user,?int $context,array $input): array {
        $this->authorize($user,$context);
        $d=Validator::make($input,['start'=>['required','date_format:Y-m-d'],'end'=>['required','date_format:Y-m-d','after_or_equal:start'],'todo_page'=>['sometimes','integer','min:1','max:10000'],'sidebar'=>['sometimes','boolean'],'show_completed'=>['sometimes','boolean'],'month_completed_todos'=>['sometimes','boolean']])->validate();
        abort_if(Carbon::parse($d['start'])->diffInDays(Carbon::parse($d['end']))>62,422,'表示範囲は63日以内にしてください。');
        $query=fn()=> $this->owned($user)->when(!($d['show_completed']??false),fn($q)=>$q->whereNull('completed_at'));
        $monthQuery = $query();
        if (array_key_exists('month_completed_todos', $d)) {
            $monthQuery = $this->owned($user)->where(function (Builder $items) use ($d) {
                $items->whereNull('completed_at');
                if ($d['month_completed_todos']) {
                    $items->orWhere('item_type', 'todo');
                }
            });
        }
        $month=$monthQuery->whereNotNull('start_date')->where('start_date','<=',$d['end'])->where(fn($q)=>$q->where('end_date','>=',$d['start'])->orWhere(fn($q)=>$q->whereNull('end_date')->where('start_date','>=',$d['start'])))->orderBy('start_date')->orderBy('id')->limit(501)->get();
        $todos=$query()->whereIn('item_type',['todo','deadline'])->orderByRaw('start_date IS NULL')->orderBy('start_date')->orderByRaw("COALESCE(start_time, '23:59:59')")->orderBy('id')->paginate(30,['*'],'todo_page',$d['todo_page']??1);
        if($input['sidebar']??false){$sidebar=app(PersonalTodoWorkspace::class)->sidebar($user,$context,$d['show_completed']??false);}
        return ['items'=>$month->take(500)->map(fn($i)=>$this->row($i))->values()->all(),'truncated'=>$month->count()>500,
            'todos'=>array_map(fn($i)=>$this->row($i),$todos->items()),'todo_total'=>$todos->total(),'todo_page'=>$todos->currentPage(),'todo_last_page'=>$todos->lastPage(),...($sidebar??[])];
    }
    public function create(User $user,?int $context,array $input): array {
        $this->authorize($user,$context);$d=$this->validate($input);$d=app(PersonalTodoRecurrence::class)->prepare($d);
        $key=Validator::make($input,['request_key'=>['required','uuid']])->validate()['request_key'];
        $hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
        return DB::transaction(function()use($user,$d,$key,$hash){
            // Serialize only this owner's creates, including retries after lost responses.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $item=$this->owned($user)->withTrashed()->where('request_key',$key)->first();
            if($item){abort_if($item->trashed(),410,'この予定は削除済みです。再送しても作成しません。');abort_unless(hash_equals($item->request_hash,$hash),409,'同じ保存キーで内容が変わっています。再送前の内容を確認してください。');return ['item'=>$this->row($item),'replayed'=>true];}
            $this->checkMetadata($user,$d);
            $item=PersonalCalendarItem::create($d+['company_id'=>$user->company_id,'user_id'=>$user->id,'request_key'=>$key,'request_hash'=>$hash]);
            return ['item'=>$this->row($item->fresh()),'replayed'=>false];
        },3);
    }
    public function mutate(User $user,?int $context,int $id,array $input,string $operation): ?array {
        $this->authorize($user,$context);
        $v=Validator::make($input,['version'=>['required','integer','min:1']])->validate()['version'];
        $data=$operation==='update'?$this->validate($input):[];
        $completed=$operation==='complete'?Validator::make($input,['completed'=>['required','boolean']])->validate()['completed']:null;
        return DB::transaction(function()use($user,$id,$v,$operation,$data,$completed){
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $item=$this->owned($user)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($item->version===(int)$v,409,'ほかの画面で更新されています。入力を控えて再読み込みしてください。');
            if($operation==='delete'){$item->delete();return null;}
            if($operation==='complete'){
                abort_if($item->item_type === 'memo', 422, '日付メモには完了状態がありません。');
                $receipt=app(PersonalTodoRecurrence::class)->complete($item,(bool)$completed);
                $item->completed_at=$completed?($item->completed_at??Carbon::now('Asia/Tokyo')):null;
            } else {
                if ($data['item_type'] === 'memo' && $item->completed_at) {
                    throw ValidationException::withMessages(['item_type' => '完了済みの項目は日付メモへ変更できません。']);
                }
                $changes=app(PersonalTodoRecurrence::class)->prepare($data,$item);
                $this->checkMetadata($user,$changes,$item);$item->fill($changes);
            }
            $item->version++;$item->save();return $this->row($item)+['repeat_result'=>$receipt??null];
        },3);
    }
}
