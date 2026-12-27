<?php

namespace App\Http\Controllers\Ondemand\Concerns;

use App\Models\Company;
use App\Models\Ondemand\OndemandImport;
use App\Services\Ondemand\Access;

trait AuthorizesOndemand
{
    /** 登録や変更ができる人か確かめて、対象の会社IDを返す */
    protected function ondemandCompanyId($user): int
    {
        abort_unless(Access::level($user) === Access::MANAGE, 403, 'この操作はできません。');

        return $this->targetCompanyId($user);
    }

    /** 見ることができる人か確かめて、対象の会社IDを返す */
    protected function ondemandViewCompanyId($user): int
    {
        abort_unless(Access::level($user) !== null, 403, 'Ondemand エリアは利用できません。');

        return $this->targetCompanyId($user);
    }

    private function targetCompanyId($user): int
    {
        if (! $user->isSuperAdmin()) {
            return (int) $user->company_id;
        }
        $context = session('superadmin_context.company_id');
        if ($context && Company::whereKey($context)->where('company_type', 'sunbrain')->exists()) {
            return (int) $context;
        }
        $companyId = OndemandImport::where('is_active', true)->value('company_id')
            ?? Company::where('company_type', 'sunbrain')->value('id');
        abort_unless($companyId, 404);

        return (int) $companyId;
    }
}
