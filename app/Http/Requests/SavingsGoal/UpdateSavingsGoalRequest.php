<?php

namespace App\Http\Requests\SavingsGoal;

use App\Enums\SavingsGoalStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSavingsGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $goal = $this->route('savingsGoal');

        return $this->user() !== null && $goal !== null && $this->user()->can('update', $goal);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'target_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'wallet_id' => ['nullable', 'integer', 'exists:wallets,id'],
            'target_date' => ['nullable', 'date'],
            'status' => ['sometimes', 'required', Rule::enum(SavingsGoalStatus::class)],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
