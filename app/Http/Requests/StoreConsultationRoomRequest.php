<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConsultationRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === UserRole::Admin
            && $user->clinic_id !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('room_number'))) {
            $this->merge([
                'room_number' => trim($this->input('room_number')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'room_number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('consultation_rooms', 'room_number')
                    ->where('clinic_id', $this->user()?->clinic_id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'room_number.unique' => 'A consultation room with this name already exists in your clinic.',
        ];
    }
}
