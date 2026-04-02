<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class SelectRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'card_index' => [
                'required',
                'integer',
                'min:0',
                function ($attribute, $value, $fail) {
                    $game = $this->route('game');
                    $settings = $game->settings ?? [];
                    $availableRoles = $settings['available_roles'] ?? [];

                    if ($value >= count($availableRoles)) {
                        $fail('Неверный индекс карты.');
                    }
                }
            ]
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            'card_index.required' => 'Необходимо выбрать карту',
            'card_index.integer' => 'Индекс карты должен быть числом',
            'card_index.min' => 'Неверный индекс карты',
        ];
    }

    /**
     * Get the card index from validated data.
     */
    public function getCardIndex(): int
    {
        return $this->validated()['card_index'];
    }
}
