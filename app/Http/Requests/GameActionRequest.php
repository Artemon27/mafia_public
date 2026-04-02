<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class GameActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'target_id' => [
                'nullable',
                'integer',
                'exists:game_players,id'
            ],
            'execute' => [
                'nullable',
                'boolean'
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'target_id.integer' => 'Некорректный ID цели',
            'target_id.exists' => 'Указанный игрок не найден',
            'execute.boolean' => 'Некорректное значение для голосования',
        ];
    }
}
