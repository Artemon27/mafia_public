import { Game, GamePlayer } from '@/types';
import { Button } from '@/components/ui/button';
import { Target, Moon, Sun, Clock } from 'lucide-react';
import { GamePhase, GameStatus, Role } from '@/types/enums';

interface GameRoleCardProps {
    currentPlayer: GamePlayer;
    game: Game;
    phaseTimeLeft: number;
    canStart: boolean;
    isVoting: boolean;
    onStartGame: () => void;
    onAddBot: () => void;
    onShowRoleSelection: () => void;
    canPlayerAct: boolean;
}

export function GameRoleCard({
    currentPlayer,
    game,
    phaseTimeLeft,
    canStart,
    isVoting,
    onStartGame,
    onAddBot,
    onShowRoleSelection,
    canPlayerAct,
}: GameRoleCardProps) {
    const getRoleImage = (role: Role) => {
        return '/images/roles/default.jpg';
    };

    const getRoleDescription = (role: Role) => {
        switch (role) {
            case Role.MAFIA:
                return 'Вы должны убить всех граждан';
            case Role.MANIAC:
                return 'Вы должны убить всех игроков';
            case Role.DOCTOR:
                return 'Вы должны лечить граждан';
            case Role.KOMISSAR:
                return 'Вы должны проверять игроков и защищать их';
            case Role.SERGEANT:
                return 'Вы должны найти и казнить мафию и маньяка. При смерти Комиссара вы становитесь Комиссаром.';
            case Role.CITIZEN:
                return 'Вы должны найти и казнить мафию и маньяка';
            case Role.UNASSIGNED:
                return 'Ожидание начала игры и распределения ролей...';
            default:
                return 'Ожидание начала игры...';
        }
    };

    const getPhaseIcon = () => {
        switch (game.phase) {
            case GamePhase.ROLE_SELECTION:
                return <Target className="w-5 h-5 text-purple-500" />;
            case GamePhase.DAY:
                return <Sun className="w-5 h-5 text-yellow-500" />;
            case GamePhase.NIGHT:
                return <Moon className="w-5 h-5 text-blue-500" />;
            case GamePhase.EVENING:
                return <Clock className="w-5 h-5 text-orange-500" />;
            default:
                return null;
        }
    };

    return (
        <div className="w-96 bg-gray-900 border-r border-red-800 p-6">
            {game.status === GameStatus.WAITING ? (
                // Лобби игры
                <div className="text-center">
                    <h2 className="text-xl font-bold mb-4">Лобби игры</h2>
                    <p className="text-gray-300 mb-6">Ожидание игроков...</p>

                    {/* Кнопка добавления бота */}
                    {currentPlayer.user_id === game.creator_id &&
                     game.with_bots &&
                     game.current_players < game.max_players && (
                        <Button
                            onClick={onAddBot}
                            className="w-full bg-blue-700 hover:bg-blue-800 mb-4"
                            disabled={isVoting}
                        >
                            {isVoting ? 'Добавление...' : 'Добавить бота'}
                        </Button>
                    )}

                    {canStart && (
                        <Button
                            onClick={onStartGame}
                            className="w-full bg-red-700 hover:bg-red-800 mb-4"
                        >
                            Начать игру
                        </Button>
                    )}

                    <div className="text-sm text-gray-400">
                        Игроков: {game.current_players}/{game.max_players}
                    </div>
                </div>
            ) : (
                // Карточка роли в игре
                <div className="text-center">
                    {/* Role Card */}
                    <div className="bg-gradient-to-b from-red-900 to-red-950 rounded-lg p-6 mb-6 border-2 border-red-700">
                        <div className="w-32 h-40 mx-auto mb-4 bg-gray-700 rounded-lg flex items-center justify-center">
                            <img
                                src={getRoleImage(currentPlayer.role || Role.UNASSIGNED)}
                                alt="Role"
                                className="w-full h-full object-cover rounded-lg"
                                onError={(e) => {
                                    const target = e.currentTarget;
                                    const sibling = target.nextElementSibling as HTMLElement;
                                    target.style.display = 'none';
                                    if (sibling) sibling.style.display = 'block';
                                }}
                            />
                            <div className="hidden text-white text-sm">
                                {currentPlayer.role === Role.MAFIA ? '🔫' :
                                 currentPlayer.role === Role.MANIAC ? '🔪' :
                                 currentPlayer.role === Role.DOCTOR ? '💊' :
                                 currentPlayer.role === Role.KOMISSAR ? '🕵️' :
                                 currentPlayer.role === Role.SERGEANT ? '👮' :
                                 currentPlayer.role === Role.CITIZEN ? '�‍💼' :
                                 Role.UNASSIGNED ? '🎭' : '👤'}
                            </div>
                        </div>

                        <h3 className="text-xl font-bold text-white mb-2">
                            {currentPlayer.role === Role.MAFIA ? 'Мафиози' :
                             currentPlayer.role === Role.MANIAC ? 'Маньяк' :
                             currentPlayer.role === Role.DOCTOR ? 'Доктор' :
                             currentPlayer.role === Role.KOMISSAR ? 'Комиссар' :
                             currentPlayer.role === Role.SERGEANT ? 'Сержант' :
                             currentPlayer.role === Role.CITIZEN ? 'Гражданин' :
                             currentPlayer.role === Role.UNASSIGNED ? 'Роль не назначена' :
                             currentPlayer.role ? `Роль: ${currentPlayer.role}` : 'Роль не назначена'}
                        </h3>

                        <p className="text-sm text-gray-200">
                            {getRoleDescription(currentPlayer.role || Role.UNASSIGNED)}
                        </p>
                    </div>

                    {/* Game Phase */}
                    <div className="flex items-center justify-center gap-2 mb-4">
                        {getPhaseIcon()}
                        <span className="font-medium capitalize">
                            {game.phase === GamePhase.ROLE_SELECTION ? 'Выбор ролей' :
                             game.phase === GamePhase.DAY ? `День ${game.day_number || 1}` :
                             game.phase === GamePhase.NIGHT ? `Ночь ${game.day_number || 1}` :
                             game.phase === GamePhase.EVENING ? `Вечер ${game.day_number || 1}` : 'Игра'}
                        </span>
                        {game.status === GameStatus.IN_PROGRESS && (
                            <span className="text-sm text-yellow-400">
                                ({phaseTimeLeft}с)
                            </span>
                        )}
                    </div>

                    {/* Role Selection Notification */}
                    {game.phase === GamePhase.ROLE_SELECTION && (
                        <div className="mb-4 p-3 bg-purple-900 rounded-lg border border-purple-600">
                            <p className="text-sm text-purple-200 text-center mb-2">
                                Идет выбор ролей карточками
                            </p>
                            <Button
                                onClick={onShowRoleSelection}
                                className="w-full bg-purple-700 hover:bg-purple-600 text-white"
                            >
                                Выбрать роль
                            </Button>
                        </div>
                    )}

                    {/* Action Instructions */}
                    {canPlayerAct && (
                        <div className="space-y-2">
                            {game.phase === GamePhase.NIGHT && [Role.MAFIA, Role.MANIAC, Role.DOCTOR, Role.KOMISSAR].includes(currentPlayer.role || Role.UNASSIGNED) && (
                                <p className="text-sm text-gray-300 mb-2">
                                    Выберите цель для {
                                        currentPlayer.role === Role.MAFIA ? 'убийства' :
                                        currentPlayer.role === Role.MANIAC ? 'нападения' :
                                        currentPlayer.role === Role.DOCTOR ? 'лечения' :
                                        currentPlayer.role === Role.KOMISSAR ? 'проверки' : 'действия'
                                    }
                                </p>
                            )}

                            {game.phase === GamePhase.EVENING && game.nominated_player_id && (
                                <div className="text-sm text-orange-400 mb-2 p-2 bg-orange-900 rounded">
                                    На казнь выдвинут: {(game.players || []).find(p => p.id === game.nominated_player_id)?.user.name || 'Неизвестно'}
                                </div>
                            )}

                            {(game.phase === GamePhase.DAY || game.phase === GamePhase.EVENING) && (
                                <p className="text-sm text-gray-300 mb-2">
                                    {game.phase === GamePhase.EVENING
                                        ? 'Голосование за казнь выдвинутого игрока'
                                        : 'Выберите игрока для голосования'
                                    }
                                </p>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
