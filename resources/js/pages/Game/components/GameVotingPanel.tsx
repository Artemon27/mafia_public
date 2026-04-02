import { Game, GamePlayer } from '@/types';
import { Button } from '@/components/ui/button';
import { GamePhase } from '@/types/enums';

interface GameVotingPanelProps {
    game: Game;
    currentPlayer: GamePlayer;
    hasVotedInEvening: boolean;
    isVoting: boolean;
    onExecuteVote: (execute: boolean) => void;
}

export function GameVotingPanel({
    game,
    currentPlayer,
    hasVotedInEvening,
    isVoting,
    onExecuteVote,
}: GameVotingPanelProps) {
    // Показываем только в вечерней фазе с номинированным игроком
    if (game.phase !== GamePhase.EVENING || !game.nominated_player_id) {
        return null;
    }

    // Если игрок мертв или сам номинирован - не показываем
    if (!currentPlayer.is_alive || game.nominated_player_id === currentPlayer.id) {
        return null;
    }

    // Если уже проголосовал
    if (hasVotedInEvening) {
        return (
            <div className="p-4 border-t border-red-800 bg-green-900 bg-opacity-50">
                <div className="text-center">
                    <span className="text-green-400 font-medium">
                        ✓ Вы уже проголосовали
                    </span>
                </div>
            </div>
        );
    }

    // Активная панель голосования
    return (
        <div className="p-4 border-t border-red-800 bg-red-900 bg-opacity-50">
            <div className="text-center mb-3">
                <span className="text-red-400 font-medium">
                    Голосование за казнь: {(game.players || []).find(p => p.id === game.nominated_player_id)?.user.name}
                </span>
            </div>

            {/* Отображение текущих голосов */}
            {game.actions && game.actions.length > 0 && (
                <div className="mb-3 text-center text-sm text-gray-300">
                    {(() => {
                        const executeVotes = game.actions.filter(action =>
                            action.action_type === 'execute' && action.phase === 'evening'
                        );
                        const pardonVotes = game.actions.filter(action =>
                            action.action_type === 'pardon' && action.phase === 'evening'
                        );

                        const executeNames = executeVotes.map(vote => vote.player?.user?.name || 'Неизвестно').join(', ');
                        const pardonNames = pardonVotes.map(vote => vote.player?.user?.name || 'Неизвестно').join(', ');

                        return (
                            <div className="space-y-1">
                                {executeVotes.length > 0 && (
                                    <div className="text-red-400">
                                        За казнь ({executeVotes.length}): {executeNames}
                                    </div>
                                )}
                                {pardonVotes.length > 0 && (
                                    <div className="text-green-400">
                                        За помилование ({pardonVotes.length}): {pardonNames}
                                    </div>
                                )}
                                {executeVotes.length === 0 && pardonVotes.length === 0 && (
                                    <div className="text-gray-400">Голосов пока нет</div>
                                )}
                            </div>
                        );
                    })()}
                </div>
            )}

            {/* Кнопки голосования */}
            <div className="flex gap-4 justify-center">
                <Button
                    onClick={() => onExecuteVote(true)}
                    disabled={isVoting}
                    className="bg-red-700 hover:bg-red-800 px-8 py-2"
                >
                    {isVoting ? 'Голосуется...' : 'Казнить'}
                </Button>
                <Button
                    onClick={() => onExecuteVote(false)}
                    disabled={isVoting}
                    className="bg-green-700 hover:bg-green-800 px-8 py-2"
                >
                    {isVoting ? 'Голосуется...' : 'Помиловать'}
                </Button>
            </div>
        </div>
    );
}
