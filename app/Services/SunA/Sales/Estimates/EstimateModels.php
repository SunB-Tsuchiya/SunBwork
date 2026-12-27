<?php

namespace App\Services\SunA\Sales\Estimates;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// 参照する実績の「モデル」(誰の見積の実績か)。一覧は見積用DBの suna_est_models、会社と担当者の名前はSunBwork本体から引く。
class EstimateModels
{
    /**
     * この人が使えるモデル。使う人を限定する仕組みを足すときは、ここだけを直す(問い合わせはすべてこの結果で確かめる)。
     * 今は、SuperAdmin は全部、それ以外は同じ会社のモデル。
     */
    public static function availableTo(?User $user): array
    {
        // 実績DBを置いていない環境(本番など)では、モデルなし
        if (! $user || ! config('database.connections.estimates.database')) {
            return [];
        }
        try {
            $models = DB::connection('estimates')->table('suna_est_models')
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('company_id', $user->company_id))
                ->orderBy('company_id')->orderBy('id')->get();
        } catch (QueryException $e) {
            report($e);

            return [];
        }
        $companies = DB::table('companies')->whereIn('id', $models->pluck('company_id'))->pluck('name', 'id');
        $owners = DB::table('users')->whereIn('id', $models->pluck('owner_user_id')->filter())->pluck('name', 'id');

        return $models->map(fn ($m) => [
            'id' => (int) $m->id, 'name' => $m->name,
            'company_id' => (int) $m->company_id, 'company' => $companies[$m->company_id] ?? '',
            'owner_user_id' => $m->owner_user_id === null ? null : (int) $m->owner_user_id,
            'owner' => $owners[$m->owner_user_id] ?? '',
            'department_id' => $m->department_id === null ? null : (int) $m->department_id,
        ])->all();
    }

    /** 最初に選ぶモデル: 自分のモデル → 自分の部署 → 自分の会社 → 一覧の先頭 */
    public static function defaultId(array $models, ?int $userId, ?int $departmentId, ?int $companyId): ?int
    {
        foreach (['owner_user_id' => $userId, 'department_id' => $departmentId, 'company_id' => $companyId] as $column => $value) {
            foreach ($value === null ? [] : $models as $m) {
                if ($m[$column] === $value) {
                    return $m['id'];
                }
            }
        }

        return $models[0]['id'] ?? null;
    }
}
