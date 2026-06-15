<?php

namespace App\Http\Requests;

use App\Services\CashRegisterStatus;
use Illuminate\Foundation\Http\FormRequest;

class CloseCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $register = $this->route('cash_register');
        $isStale = $register
            && $register->open_date->lt(CashRegisterStatus::currentBusinessDay());

        $rules = [
            'closing_amount' => ['required', 'numeric', 'min:0'],
            'closing_note' => ['string', 'max:500'],
        ];

        if ($isStale) {
            $rules['closing_note'][] = 'required';
            $rules['closing_note'][] = 'min:5';
        } else {
            $rules['closing_note'][] = 'nullable';
        }

        return $rules;
    }
}
