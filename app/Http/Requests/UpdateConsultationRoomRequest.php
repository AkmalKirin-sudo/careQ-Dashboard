<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\ConsultationRoom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateConsultationRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $room = $this->route('room');

        if ($user === null || $user->role !== UserRole::Admin || $user->clinic_id === null) {
            return false;
        }

        return $room instanceof ConsultationRoom && $room->clinic_id === $user->clinic_id;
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
        /** @var ConsultationRoom|null $room */
        $room = $this->route('room');

        return [
            'room_number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('consultation_rooms', 'room_number')
                    ->where('clinic_id', $this->user()?->clinic_id)
                    ->ignore($room?->id),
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
