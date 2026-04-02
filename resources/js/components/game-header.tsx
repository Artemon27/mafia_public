import { router } from '@inertiajs/react';
import { Game } from '@/types';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Home, Menu } from 'lucide-react';

interface GameHeaderProps {
    currentTab: 'lobby' | 'game';
    currentGame?: Game;
    userGames?: Game[];
    onGameChange?: (gameId: string) => void;
    onGoToLobby?: () => void;
}

export function GameHeader({
    currentTab,
    currentGame,
    userGames = [],
    onGameChange,
    onGoToLobby
}: GameHeaderProps) {
    const handleLogout = () => {
        router.post(route('logout'));
    };

    return (
        <div className="flex bg-red-900 items-center">
            {currentTab === 'game' ? (
                <Button
                    onClick={onGoToLobby}
                    className="px-6 py-3 bg-red-800 hover:bg-red-700 text-white font-medium rounded-none"
                >
                    <Home className="w-4 h-4 mr-2" />
                    В зал
                </Button>
            ) : (
                <div className="px-6 py-3 bg-red-800 text-white font-medium">
                    Зал
                </div>
            )}

            <div className="px-6 py-3 bg-red-900 text-white font-medium">
                <Select
                    value={currentGame?.id.toString()}
                    onValueChange={onGameChange}
                >
                    <SelectTrigger className="w-48 border-red-700 bg-red-900 text-white">
                        <SelectValue placeholder={currentTab === 'lobby' ? 'Мои игры' : 'Выберите игру'} />
                    </SelectTrigger>
                    <SelectContent className="bg-red-900 border-red-700">
                        {userGames.map((userGame) => (
                            <SelectItem
                                key={userGame.id}
                                value={userGame.id.toString()}
                                className="text-white hover:bg-red-800"
                            >
                                {userGame.name} ({userGame.status === 'waiting' ? 'Лобби' : 'В игре'})
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <div className="px-6 py-3 bg-red-900 text-white font-medium">
                ***В РАЗРАБОТКЕ*** version 0.1.0
            </div>

            {/* Меню селект вместо кнопки выхода */}
            <div className="px-6 py-3 bg-red-900 text-white font-medium ml-auto">
                <Select onValueChange={(value) => {
                    if (value === 'logout') {
                        handleLogout();
                    }
                }}>
                    <SelectTrigger className="w-24 border-red-700 bg-red-900 text-white [&>svg]:hidden">
                        <Menu className="w-4 h-4 mr-1" />
                        <SelectValue placeholder="Меню" />
                    </SelectTrigger>
                    <SelectContent className="bg-red-900 border-red-700">
                        <SelectItem
                            value="logout"
                            className="text-white hover:bg-red-800 cursor-pointer"
                        >
                            Выход
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}
