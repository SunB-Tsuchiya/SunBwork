<?php

namespace App\Models\Ondemand;

/** 見積・精算の表は、設定があれば専用のDBを使う */
trait UsesEstimateConnection
{
    public function getConnectionName()
    {
        return config('database.estimate_connection') ?? parent::getConnectionName();
    }
}
