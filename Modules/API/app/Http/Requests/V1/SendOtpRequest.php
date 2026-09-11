<?php

declare(strict_types=1);

namespace Modules\API\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'purpose' => ['nullable', 'string', 'in:login,register,password_reset,phone_change'],
        ];
    }
}
