<?php

namespace App\Http\Requests\Chat;

use App\Service\PhoneNormalizeService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class StoreMessage extends FormRequest
{
    #[Override]
    protected function prepareForValidation(): void
    {
        $phoneNormalize = app(PhoneNormalizeService::class);
        if ($this->has('receiver_phone') && $this->input('receiver_phone') !== null) {
            $this->merge([
                'receiver_phone' => $phoneNormalize->normalize(
                    $this->input('receiver_phone')
                ),
            ]);
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'receiver_phone' => [
                'required',
                'string',
                'exists:users,phone',
                'regex:/^\+20(10|11|12|15)[0-9]{8}$/',
            ],
            'message' => 'required|string|min:1|max:500',
            'conversation_id' => 'nullable|integer|exists:conversations,id',
        ];
    }
}
