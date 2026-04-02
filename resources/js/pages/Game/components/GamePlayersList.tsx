import { Game, GamePlayer } from '@/types';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Crown } from 'lucide-react';
import { Role } from '@/types/enums';
import { useMemo } from 'react';

interface GamePlayersListProps {
    game: Game;
    currentPlayer: GamePlayer;
    currentUserId: number;
    selectedTarget: number | null;
    onSelectTarget: (playerId: number | null) => void;
    onPlayerDoubleClick: (player: GamePlayer) => void;
    canPlayerAct: boolean;
    hasVotedInDay: boolean;
    hasActedInNight: boolean;
    isVoting: boolean;
    getVoteCount: (playerId: number) => number;
    getVoters: (playerId: number) => any[];
    canSeePlayerRole: (player: GamePlayer) => boolean;
    onVote: () => void;
    onNightAction: () => void;
}

export function GamePlayersList({
    game,
    currentPlayer,
    currentUserId,
    selectedTarget,
    onSelectTarget,
    onPlayerDoubleClick,
    canPlayerAct,
    hasVotedInDay,
    hasActedInNight,
    isVoting,
    getVoteCount,
    getVoters,
    canSeePlayerRole,
    onVote,
    onNightAction,
}: GamePlayersListProps) {

    const visiblePlayers = useMemo(() => {
        const players = game.players || [];
        const alive: GamePlayer[] = [];
        const dead: GamePlayer[] = [];
      
        for (const p of players) {
          (p.is_alive ? alive : dead).push(p);
        }
      
        return [...alive, ...dead];
      }, [game.players]);

    return (
        <div className="w-80 bg-gray-900 border-l border-red-800 flex flex-col">
            {/* Header */}
            <div className="p-4 border-b border-red-800">
                <div className="flex justify-between items-center mb-4">
                    <h3 className="font-medium">В игре</h3>
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline">Друзья</Button>
                        <Button size="sm" variant="outline">Настройки</Button>
                    </div>
                </div>
            </div>

            {/* Players List */}
            <div className="flex-1 overflow-y-auto p-4 min-h-0">
                {visiblePlayers
                    .map((player) => {
                    const voteCount = getVoteCount(player.id);
                    const canSeeRole = canSeePlayerRole(player);

                    return (
                        <div
                            key={player.id}
                            className={`flex items-center justify-between py-2 px-3 rounded mb-2 transition-colors cursor-pointer ${
                                !player.is_alive ? 'bg-red-950 opacity-50' :
                                selectedTarget === player.id ? 'bg-red-800' : 'hover:bg-gray-800'
                            }`}
                            onClick={() => {
                                if (canPlayerAct && player.is_alive && player.id !== currentPlayer.id) {
                                    onSelectTarget(selectedTarget === player.id ? null : player.id);
                                }
                            }}
                            onDoubleClick={() => {
                                if (player.user_id !== currentUserId) {
                                    onPlayerDoubleClick(player);
                                }
                            }}
                            title={player.user_id !== currentUserId ? 'Двойной клик - написать личное сообщение' : ''}
                        >
                            <div className="flex items-center gap-2 flex-1 min-w-0">
                                <div className="w-4 h-4 bg-yellow-500 rounded-sm flex items-center justify-center flex-shrink-0">
                                    {player.user_id === game.creator_id ? (
                                        <Crown className="w-2 h-2 text-black" />
                                    ) : (
                                        <div className="w-2 h-2 bg-gray-600 rounded-full" />
                                    )}
                                </div>
                                <span className={`text-sm ${!player.is_alive ? 'line-through' : ''}`}>
                                    {player.user.name}
                                    {canSeeRole && player.role && game.status !== 'waiting' && player.role !== 'unassigned' && (
                                        <span className={`${!player.is_alive ? 'text-red-400' : 'text-yellow-400'}`}> - {
                                            player.role === Role.MAFIA ? 'Мафиози' :
                                            player.role === Role.MANIAC ? 'Маньяк' :
                                            player.role === Role.DOCTOR ? 'Доктор' :
                                            player.role === Role.KOMISSAR ? 'Комиссар' :
                                            player.role === Role.SERGEANT ? 'Сержант' :
                                            player.role === Role.CITIZEN ? 'Гражданин' : ''
                                        }</span>
                                    )}
                                    {player.is_bot && <span className="text-xs text-gray-400"> (бот)</span>}
                                </span>
                                {!player.is_alive && (
                                    <Badge variant="destructive" className="text-xs flex-shrink-0">
                                        Мертв
                                    </Badge>
                                )}
                            </div>

                            <div className="flex items-center gap-2">
                                {voteCount > 0 && (
                                    <div className="relative group">
                                        <Badge variant="outline" className="text-xs bg-red-700 text-white cursor-help">
                                            {voteCount}
                                        </Badge>
                                        {/* Tooltip */}
                                        <div className="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 px-2 py-1 bg-gray-800 text-white text-xs rounded shadow-lg opacity-0 group-hover:opacity-100 transition-opacity z-10 whitespace-nowrap">
                                            {(() => {
                                                const voters = getVoters(player.id);
                                                if (voters.length === 0) return 'Нет голосов';

                                                const voterNames = voters
                                                    .map(vote => vote.player?.user?.name || 'Неизвестно')
                                                    .join(', ');

                                                const actionText = game.phase === 'evening' ?
                                                    (voters[0]?.action_type === 'execute' ? 'За казнь:' : 'За помилование:') :
                                                    game.phase === 'night' ?
                                                    (() => {
                                                        const actionType = voters[0]?.action_type;
                                                        return actionType === 'kill' ? 'Убийство:' :
                                                               actionType === 'stab' ? 'Нападение:' :
                                                               actionType === 'heal' ? 'Лечение:' :
                                                               actionType === 'check' ? 'Проверка:' : 'Действие:';
                                                    })() :
                                                    'Голоса:';

                                                return `${actionText} ${voterNames}`;
                                            })()}
                                        </div>
                                    </div>
                                )}
                                {selectedTarget === player.id && canPlayerAct && (
                                    <div className="text-xs text-red-400">
                                        Выбран
                                    </div>
                                )}
                            </div>
                        </div>
                    );
                })}
            </div>

            {/* Action Buttons */}
            {canPlayerAct && selectedTarget && game.phase !== 'evening' && !hasVotedInDay && !hasActedInNight && (
                <div className="p-4 border-t border-red-800 flex-shrink-0">
                    {game.phase === 'night' ? (
                        <Button
                            onClick={onNightAction}
                            disabled={isVoting}
                            className="w-full bg-red-700 hover:bg-red-800"
                        >
                            {isVoting ? 'Выполняется...' :
                             currentPlayer.role === 'mafia' ? 'Убить' :
                             currentPlayer.role === 'maniac' ? 'Зарезать' :
                             currentPlayer.role === 'doctor' ? 'Лечить' :
                             currentPlayer.role === 'komissar' ? 'Проверить' : 'Действовать'}
                        </Button>
                    ) : (
                        <Button
                            onClick={onVote}
                            disabled={isVoting || !selectedTarget}
                            className="w-full bg-red-700 hover:bg-red-800"
                        >
                            {isVoting ? 'Голосуется...' : 'Проголосовать'}
                        </Button>
                    )}
                </div>
            )}

            {/* Already Voted Message */}
            {canPlayerAct && game.phase !== 'evening' && (hasVotedInDay || hasActedInNight) && (
                <div className="p-4 border-t border-red-800 bg-green-900 bg-opacity-50">
                    <div className="text-center">
                        <span className="text-green-400 font-medium">
                            ✓ {game.phase === 'day' ? 'Вы уже проголосовали' : 'Вы уже совершили действие'}
                        </span>
                    </div>
                </div>
            )}

            {/* Game Status */}
            <div className="p-4 border-t border-red-800 flex-shrink-0">
                <div className="text-sm text-gray-400 space-y-1">
                    <div>Статус: {game.status === 'waiting' ? 'Ожидание игроков' :
                                game.status === 'in_progress' ? 'В игре' :
                                game.status === 'finished' ? 'Завершена' : 'Неизвестно'}</div>
                    {game.status === 'in_progress' && game.phase && (
                        <div>Фаза: {game.phase === 'day' ? 'День' :
                                   game.phase === 'night' ? 'Ночь' : 'Вечер'}</div>
                    )}
                    <div>Живых: {(game.players || []).filter(p => p.is_alive).length}</div>
                </div>
            </div>
        </div>
    );
}
