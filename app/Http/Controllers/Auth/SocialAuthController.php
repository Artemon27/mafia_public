<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SocialAuthController extends Controller
{
    public function __construct(
        private AuthService $authService
    ) {}

    /**
     * Перенаправление на Google для авторизации
     */
    public function redirectToGoogle(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Обработка callback от Google
     */
    public function handleGoogleCallback()
    {
        try {
            $user = $this->authService->handleGoogleCallback();

            return redirect()->intended('/games');
        } catch (\Exception $e) {
            return redirect()->route('home')->with('error', 'Ошибка авторизации: ' . $e->getMessage());
        }
    }
}
