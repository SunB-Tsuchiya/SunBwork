<?php

namespace Tests\Feature\Ondemand\Concerns;

use App\Models\Company;
use App\Models\Ondemand\OndemandAccessSetting;

/** テストで作る会社は、オンデマンドを表示する設定にする */
trait EnablesOndemand
{
    protected function setUpEnablesOndemand(): void
    {
        Company::created(fn (Company $company) => OndemandAccessSetting::create(['company_id' => $company->id, 'enabled' => true]));
    }
}
