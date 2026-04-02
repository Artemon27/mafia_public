<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        $rules = [
            'message' => [
                'required',
                'string',
                'min:1',
                'max:500',
                'regex:/^[^<>]*$/u' // Запрещаем HTML теги
            ],
            'is_private' => [
                'boolean'
            ],
            'reply_to' => [
                'nullable',
                'integer',
                'exists:users,id'
            ]
        ];

        // Если это приватное сообщение, reply_to становится обязательным
        if ($this->boolean('is_private')) {
            $rules['reply_to'] = [
                'required',
                'integer',
                'exists:users,id'
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'message.required' => 'Сообщение не может быть пустым',
            'message.min' => 'Сообщение слишком короткое',
            'message.max' => 'Сообщение не должно превышать 500 символов',
            'message.regex' => 'Сообщение содержит недопустимые символы',
            'reply_to.required' => 'Для приватного сообщения необходимо указать получателя',
            'reply_to.exists' => 'Указанный пользователь не найден',
        ];
    }
}
