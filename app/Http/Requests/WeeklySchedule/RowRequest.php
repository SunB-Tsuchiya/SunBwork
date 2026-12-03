<?php

namespace App\Http\Requests\WeeklySchedule;

use Illuminate\Foundation\Http\FormRequest;

/** 週間スケジュールの行の入力検証（権限判定はコントローラーで WeeklyScheduleAccess を通す） */
class RowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $isStore = $this->isMethod('post');

        return [
            // 新規時のみ必須。更新時は送られた項目だけ更新する（行単位の保存のため）
            'team_id' => [$isStore ? 'required' : 'prohibited', 'integer', 'exists:teams,id'],
            'week_start' => [$isStore ? 'required' : 'prohibited', 'date_format:Y-m-d'],
            'user_id' => [$isStore ? 'required' : 'sometimes', 'integer', 'exists:users,id'],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'client_id' => ['sometimes', 'nullable', 'integer', 'exists:clients,id'],
            'item_name' => ['sometimes', 'nullable', 'string', 'max:500'],
            'project_job_id' => ['sometimes', 'nullable', 'integer', 'exists:project_jobs,id'],
            'is_new' => ['sometimes', 'boolean'],
            'sales_rep_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page_count' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
