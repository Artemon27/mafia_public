<?php

use App\Enums\GameType;
use App\Services\GameService;

test('calculate role distribution for classic game with 4 players', function () {
    $gameService = app(GameService::class);

    $distribution = $gameService->calculateRoleDistribution(4, GameType::CLASSIC);

    expect($distribution)->toBe([
        'mafia' => 1,
        'maniac' => 0,
        'doctor' => 0,
        'komissar' => 0,
        'citizen' => 3,
    ]);
});

test('calculate role distribution for classic game with 6 players', function () {
    $gameService = app(GameService::class);

    $distribution = $gameService->calculateRoleDistribution(6, GameType::CLASSIC);

    expect($distribution)->toBe([
        'mafia' => 1,
        'maniac' => 1,
        'doctor' => 0,
        'komissar' => 0,
        'citizen' => 4,
    ]);
});

test('calculate role distribution for classic game with 8 players', function () {
    $gameService = app(GameService::class);

    $distribution = $gameService->calculateRoleDistribution(8, GameType::CLASSIC);

    expect($distribution)->toBe([
        'mafia' => 2,
        'maniac' => 1,
        'doctor' => 1,
        'komissar' => 1,
        'citizen' => 3,
    ]);
});

test('calculate role distribution for classic game with 12 players', function () {
    $gameService = app(GameService::class);

    $distribution = $gameService->calculateRoleDistribution(12, GameType::CLASSIC);

    expect($distribution)->toBe([
        'mafia' => 3,
        'maniac' => 1,
        'doctor' => 1,
        'komissar' => 1,
        'citizen' => 6,
    ]);
});
