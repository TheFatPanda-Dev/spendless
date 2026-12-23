<?php

namespace App\Http\Requests\Banking;

use App\Support\Localization\DateFormatOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManualTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merchantName = $this->input('merchant_name', $this->input('note'));
        $transactionName = $this->input('transaction_name', $this->input('label'));

        $this->merge([
            'merchant_name' => is_string($merchantName) ? trim((string) $merchantName) : null,
            'transaction_name' => is_string($transactionName) ? trim((string) $transactionName) : null,
            'date' => (string) $this->input('date', now()->toDateString()),
        ]);
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query
                    ->where('user_id', $this->user()?->id)),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            'merchant_name' => ['nullable', 'string', 'max:255'],
            'transaction_name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'between:0.01,999999999999.99'],
            // "in" with a spending category records money back (e.g. a friend's cash).
            'direction' => ['nullable', 'in:in,out'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['date_format' => DateFormatOptions::validationMessage($this->user())];
    }
}
