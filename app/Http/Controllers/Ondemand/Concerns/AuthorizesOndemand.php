<?php

namespace App\Http\Controllers\Ondemand\Concerns;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandImport;

trait AuthorizesOndemand
{
    /**
     * 使える人（SuperAdmin / サン・ブレーンの Admin / オンデマンド部署の人）か確かめて、
     * 対象の会社IDを返す。
     */
    protected function ondemandCompanyId($user): int
    {
        if ($user->isSuperAdmin()) {
            $context = session('superadmin_context.company_id');
            if ($context && Company::whereKey($context)->where('company_type', 'sunbrain')->exists()) {
                return (int) $context;
            }
            $companyId = OndemandImport::where('is_active', true)->value('company_id')
                ?? Company::where('company_type', 'sunbrain')->value('id');
            abort_unless($companyId, 404);

            return (int) $companyId;
        }

        abort_unless($user->company?->company_type === 'sunbrain', 403);

        if (! $user->isAdmin()) {
            $department = Department::find($user->department_id);
            abort_unless(
                $department && $department->module === 'ondemand' && (int) $department->company_id === (int) $user->company_id,
                403,
                'Ondemand エリアはオンデマンド部署のみアクセスできます。'
            );
        }

        return (int) $user->company_id;
    }
}
