<?php

namespace App\Http\Requests\SavingsGoal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SavingsGoalMovementRequest extends FormRequest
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
            'wallet_id' => ['required', 'integer', 'exists:wallets,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }
}
