<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;

class AuthService
{
    /**
     * Регистрация пользователя через email
     */
    public function registerWithEmail(array $data): User
    {
        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
    }

    /**
     * Авторизация пользователя через email
     */
    public function loginWithEmail(array $credentials): bool
    {
        return Auth::attempt($credentials);
    }

    /**
     * Обработка авторизации через Google
     */
    public function handleGoogleCallback()
    {
        $googleUser = Socialite::driver('google')->user();

        $user = User::where('email', $googleUser->getEmail())->first();

        if ($user) {
            // Обновляем Google ID и аватар если пользователь уже существует
            $user->update([
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
            ]);
        } else {
            // Создаем нового пользователя
            $user = User::create([
                'name' => $googleUser->getName(),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
                'password' => null, // Пароль не нужен для Google авторизации
            ]);
        }

        Auth::login($user);

        return $user;
    }

    /**
     * Выход пользователя
     */
    public function logout(): void
    {
        Auth::logout();
    }
}
