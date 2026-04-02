<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class HomeController extends Controller
{
    /**
     * Show the application homepage.
     */
    public function index(Request $request)
    {
        // Если пользователь авторизован, перенаправляем в игровое лобби
        if ($request->user()) {
            return redirect()->route('game.lobby');
        }

        // Для неавторизованных пользователей показываем welcome страницу
        return Inertia::render('welcome');
    }
}
