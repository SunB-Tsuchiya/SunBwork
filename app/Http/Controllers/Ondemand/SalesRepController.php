<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Concerns\ManagesSalesReps;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\PrepresSalesRep;
use Illuminate\Http\Request;

/** 営業担当管理。一覧は製版と共用(どちらで直しても両方に反映される) */
class SalesRepController extends Controller
{
    use AuthorizesOndemand;
    use ManagesSalesReps {
        index as private sharedIndex;
        store as private sharedStore;
        update as private sharedUpdate;
        destroy as private sharedDestroy;
    }

    public function index()
    {
        $this->ondemandCompanyId(request()->user());

        return $this->sharedIndex();
    }

    public function store(Request $request)
    {
        $this->ondemandCompanyId($request->user());

        return $this->sharedStore($request);
    }

    public function update(Request $request, PrepresSalesRep $salesRep)
    {
        $this->ondemandCompanyId($request->user());

        return $this->sharedUpdate($request, $salesRep);
    }

    public function destroy(PrepresSalesRep $salesRep)
    {
        $this->ondemandCompanyId(request()->user());

        return $this->sharedDestroy($salesRep);
    }

    protected function salesRepsViewName(): string
    {
        return 'Ondemand/SalesReps/Index';
    }

    protected function authorizeRoleAction($user): void
    {
        $this->ondemandCompanyId($user);
    }
}
