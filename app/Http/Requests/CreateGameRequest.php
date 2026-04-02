<?php

namespace App\Http\Requests;

use App\Enums\GameType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class CreateGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-zA-Zа-яА-Я0-9\s\-_]+$/u'
            ],
            'game_type' => [
                'required',
                'string',
                'in:' . implode(',', GameType::values())
            ],
            'max_players' => [
                'required',
                'integer',
                'min:5',
                'max:16'
            ],
            'with_bots' => [
                'boolean'
            ],
            'choose_role' => [
                'boolean'
            ],
            // Кастомные роли - валидируются только если game_type = custom
                'mafia_count' => [
                'required_if:game_type,' . GameType::CUSTOM->value,
                'integer',
                'min:0',
                function ($attribute, $value, $fail) {
                    if ($this->input('game_type') === GameType::CUSTOM->value) {
                        $maxPlayers = $this->input('max_players', 0);
                        $maxMafia = floor($maxPlayers / 5);

                        if ($value > $maxMafia) {
                            $fail("Максимальное количество мафиози для {$maxPlayers} игроков: {$maxMafia}");
                        }
                    }
                }
            ],
                'maniac_count' => [
                'required_if:game_type,' . GameType::CUSTOM->value,
                'integer',
                'min:0',
                function ($attribute, $value, $fail) {
                    if ($this->input('game_type') === GameType::CUSTOM->value) {
                        $maxPlayers = $this->input('max_players', 0);
                        $maxManiac = floor($maxPlayers / 8);

                        if ($value > $maxManiac) {
                            $fail("Максимальное количество маньяков для {$maxPlayers} игроков: {$maxManiac}");
                        }
                    }
                }
            ],
            'doctor_count' => [
                'required_if:game_type,' . GameType::CUSTOM->value,
                'integer',
                'min:0',
                function ($attribute, $value, $fail) {
                    if ($this->input('game_type') === GameType::CUSTOM->value) {
                        $maxPlayers = $this->input('max_players', 0);
                        $maxDoctor = floor($maxPlayers / 8);

                        if ($value > $maxDoctor) {
                            $fail("Максимальное количество докторов для {$maxPlayers} игроков: {$maxDoctor}");
                        }
                    }
                }
            ],
            'komissar_enabled' => [
                'boolean'
            ],
            'sergeant_enabled' => [
                'boolean'
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Название игры обязательно',
            'name.min' => 'Название игры должно содержать минимум 3 символа',
            'name.max' => 'Название игры не должно превышать 50 символов',
            'name.regex' => 'Название может содержать только буквы, цифры, пробелы, дефисы и подчеркивания',
            'game_type.required' => 'Выберите тип игры',
            'game_type.in' => 'Неверный тип игры',
            'max_players.required' => 'Укажите максимальное количество игроков',
            'max_players.min' => 'Минимальное количество игроков: 5',
            'max_players.max' => 'Максимальное количество игроков: 16',
            'max_players.integer' => 'Количество игроков должно быть числом',
            'mafia_count.required_if' => 'Укажите количество мафиози',
            'mafia_count.integer' => 'Количество мафиози должно быть числом',
            'mafia_count.min' => 'Количество мафиози не может быть отрицательным',
            'maniac_count.required_if' => 'Укажите количество маньяков',
            'maniac_count.integer' => 'Количество маньяков должно быть числом',
            'maniac_count.min' => 'Количество маньяков не может быть отрицательным',
            'doctor_count.required_if' => 'Укажите количество докторов',
            'doctor_count.integer' => 'Количество докторов должно быть числом',
            'doctor_count.min' => 'Количество докторов не может быть отрицательным',
        ];
    }

    /**
     * Дополнительная валидация после основных правил
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($this->input('game_type') === GameType::CUSTOM->value) {
                    $this->validateCustomGameRoles($validator);
                }
            }
        ];
    }

    /**
     * Валидация кастомных ролей
     */
    private function validateCustomGameRoles($validator): void
    {
        $maxPlayers = $this->input('max_players', 0);
        $mafiaCount = $this->input('mafia_count', 0);
        $maniacCount = $this->input('maniac_count', 0);
        $doctorCount = $this->input('doctor_count', 0);
        $komissarEnabled = $this->input('komissar_enabled', false);
        $sergeantEnabled = $this->input('sergeant_enabled', false);
        // Проверяем, что есть хотя бы одна злая роль
        if ($mafiaCount + $maniacCount < 1) {
            $validator->errors()->add('mafia_count', 'В игре должен быть минимум 1 мафиози или маньяк');
        }

        // Проверяем, что общее количество ролей не превышает количество игроков
        $totalSpecialRoles = $mafiaCount + $maniacCount + $doctorCount + ($komissarEnabled ? 1 : 0);
        if ($totalSpecialRoles > $maxPlayers) {
            $validator->errors()->add('max_players', 'Слишком много специальных ролей для данного количества игроков');
        }

        // Проверяем, что остается хотя бы один гражданин
        $citizenCount = $maxPlayers - $totalSpecialRoles;
        if ($citizenCount < 1) {
            $validator->errors()->add('max_players', 'Должен остаться хотя бы один гражданин');
        }

        if ($sergeantEnabled && !$komissarEnabled) {
            $validator->errors()->add('sergeant_enabled', 'Комиссар должен быть включен для включения сержанта');
        }

        if($sergeantEnabled && $maxPlayers < 15) {
            $validator->errors()->add('sergeant_enabled', 'Сержанта можно включить только для 15 и более игроков');
        }
    }

    /**
     * Возвращает валидированные данные с приведением game_type к Enum
     */
    public function validatedWithEnums(): array
    {
        $data = $this->validated();

        // Преобразуем game_type в enum
        $data['game_type'] = GameType::from($data['game_type']);

        return $data;
    }

    /**
     * Получает game_type как enum
     */
    public function getGameType(): GameType
    {
        return GameType::from($this->input('game_type', GameType::CLASSIC->value));
    }
}
