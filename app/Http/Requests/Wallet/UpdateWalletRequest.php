<?php

namespace App\Http\Requests\Wallet;

use App\Enums\WalletStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        $wallet = $this->route('wallet');

        return $this->user() !== null && $wallet !== null && $this->user()->can('update', $wallet);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'status' => ['sometimes', 'required', Rule::enum(WalletStatus::class)],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
