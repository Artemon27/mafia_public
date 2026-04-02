import React, { useState, useEffect } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Clock } from 'lucide-react';
import { Role } from '@/types/enums';

interface RoleCardSelectionProps {
    availableRolesCount: number;
    takenCards: number[]; // массив номеров занятых карт
    currentUserId: number;
    timeLeft: number;
    onCardSelect: (cardIndex: number) => Promise<{ success: boolean; role?: Role; message?: string }>;
    playerTotal: number;
    isSelectionOver: boolean;
    currentPlayerRole?: Role | null; // роль текущего игрока
    myCardIndex?: number | null; // индекс карты текущего игрока
    onClose?: () => void;
}

export function RoleCardSelection({
    availableRolesCount,
    takenCards,
    currentUserId,
    timeLeft,
    onCardSelect,
    playerTotal,
    isSelectionOver,
    currentPlayerRole,
    myCardIndex,
    onClose
}: RoleCardSelectionProps) {
    const [flippingCard, setFlippingCard] = useState<number | null>(null);
    
    // Инициализируем localSelectedCard сразу из myCardIndex
    const [localSelectedCard, setLocalSelectedCard] = useState<number | null>(
        myCardIndex !== null && myCardIndex !== undefined ? myCardIndex : null
    );
    
    // Инициализируем localSelectedRole сразу из currentPlayerRole
    const [localSelectedRole, setLocalSelectedRole] = useState<Role | null>(
        myCardIndex !== null && myCardIndex !== undefined && currentPlayerRole && currentPlayerRole !== Role.UNASSIGNED
            ? currentPlayerRole
            : null
    );
    
    const [localTakenCards, setLocalTakenCards] = useState<number[]>([]);
    const [flyingCards, setFlyingCards] = useState<number[]>([]);
    const [flyingDirections, setFlyingDirections] = useState<Record<number, string>>({});
    
    // Инициализируем hiddenCards сразу, исключая нашу карту
    const [hiddenCards, setHiddenCards] = useState<number[]>(
        myCardIndex !== null && myCardIndex !== undefined
            ? takenCards.filter(cardIndex => cardIndex !== myCardIndex)
            : takenCards
    );
    
    const [submittingCard, setSubmittingCard] = useState<number | null>(null); // какая карта сейчас отправляется

    // Массив возможных направлений полета
    const flyDirections = ['left', 'right', 'top', 'top-left', 'top-right'];

    // Отслеживаем изменения в takenCards для анимации "улетания"
    useEffect(() => {
        // Карты, которые нужно исключить из анимации улетания:
        // 1. Уже находятся в localTakenCards (обработаны локально)
        // 2. Моя выбранная карта (localSelectedCard)
        // 3. Уже скрытые карты
        // 4. Карты, которые сейчас в процессе отправки (submittingCard)
        const excludedCards = [
            ...localTakenCards,
            ...(localSelectedCard !== null ? [localSelectedCard] : []),
            ...hiddenCards,
            ...(submittingCard !== null ? [submittingCard] : [])
        ];

        const newTakenCards = takenCards.filter(cardIndex =>
            !excludedCards.includes(cardIndex)
        );

        if (newTakenCards.length > 0) {
            // Выбираем случайные направления для новых карт
            const newDirections = { ...flyingDirections };
            newTakenCards.forEach(cardIndex => {
                const randomDirection = flyDirections[Math.floor(Math.random() * flyDirections.length)];
                newDirections[cardIndex] = randomDirection;
            });
            setFlyingDirections(newDirections);

            // Запускаем анимацию "улетания" для новых карт
            setFlyingCards(prev => [...prev, ...newTakenCards]);

            // Через время анимации полностью скрываем карты
            setTimeout(() => {
                setFlyingCards(prev => prev.filter(cardIndex => !newTakenCards.includes(cardIndex)));
                setHiddenCards(prev => [...prev, ...newTakenCards]);
            }, 900);
        }
    }, [takenCards, localTakenCards, localSelectedCard, hiddenCards, submittingCard]);

    const getRoleDisplayName = (role: Role) => {
        switch (role) {
            case Role.MAFIA:
                return 'Мафиози';
            case Role.MANIAC:
                return 'Маньяк';
            case Role.DOCTOR:
                return 'Доктор';
            case Role.KOMISSAR:
                return 'Комиссар';
            case Role.SERGANT:
                return 'Сержант';
            case Role.CITIZEN:
                return 'Гражданин';
            default:
                return role;
        }
    };

    const getRoleEmoji = (role: Role) => {
        switch (role) {
            case Role.MAFIA:
                return '🔫';
            case Role.MANIAC:
                return '🔪';
            case Role.DOCTOR:
                return '💊';
            case Role.KOMISSAR:
                return '🕵️';
            case Role.SERGANT:
                return '👮';
            case Role.CITIZEN:
                return '👨‍💼';
            default:
                return '🎭';
        }
    };

    const getRoleColor = (role: Role) => {
        switch (role) {
            case Role.MAFIA:
                return 'bg-red-900 border-red-700';
            case Role.MANIAC:
                return 'bg-purple-900 border-purple-700';
            case Role.DOCTOR:
                return 'bg-green-900 border-green-700';
            case Role.KOMISSAR:
                return 'bg-blue-900 border-blue-700';
            case Role.SERGANT:
                return 'bg-yellow-900 border-yellow-700';
            case Role.CITIZEN:
                return 'bg-gray-900 border-gray-700';
            default:
                return 'bg-gray-900 border-gray-700';
        }
    };

    // Проверяем, выбрал ли текущий игрок карту
    const hasSelected = localSelectedCard !== null || (currentPlayerRole !== undefined && currentPlayerRole !== Role.UNASSIGNED && currentPlayerRole !== null);

    const handleCardClick = async (cardIndex: number) => {
        if (hasSelected || isSelectionOver || submittingCard !== null) return;

        // Проверяем, что карта не занята
        const isCardTaken = takenCards.includes(cardIndex) || localTakenCards.includes(cardIndex);
        if (isCardTaken) return;

        // ВАЖНО: Сначала сохраняем локально выбранную карту, чтобы useEffect знал, что это наша карта
        setLocalSelectedCard(cardIndex);
        setSubmittingCard(cardIndex);
        setFlippingCard(cardIndex);
        setLocalTakenCards(prev => [...prev, cardIndex]);

        // Используем промис для обработки результата
        const result = await onCardSelect(cardIndex);

        if (result.success && result.role) {
            // Сохраняем роль
            setLocalSelectedRole(result.role);

            // Задержка для анимации переворота
            setTimeout(() => {
                setFlippingCard(null);
            }, 600);
        } else {
            // Если произошла ошибка, откатываем все изменения
            setLocalSelectedCard(null);
            setLocalSelectedRole(null);
            setLocalTakenCards(prev => prev.filter(card => card !== cardIndex));
            setFlippingCard(null);
            console.error('Ошибка при выборе карты:', result.message);
        }

        setSubmittingCard(null);
    };

    const getCardColor = (cardIndex: number) => {
        const isSubmitting = submittingCard === cardIndex;
        const isTaken = takenCards.includes(cardIndex) || localTakenCards.includes(cardIndex);
        const isMySelection = localSelectedCard === cardIndex;
        const isFlipping = flippingCard === cardIndex;
        const isFlying = flyingCards.includes(cardIndex);
        const isHidden = hiddenCards.includes(cardIndex);

        if (isHidden) return 'hidden';
        if (isMySelection && localSelectedRole) return getRoleColor(localSelectedRole);
        if (isMySelection) return 'bg-green-700 border-green-500';
        if (isFlying) return 'bg-red-700 border-red-500';
        if (isFlipping || isSubmitting) return 'bg-purple-700 border-purple-500';
        return 'bg-gray-900 border-gray-600 hover:bg-gray-800';
    };

    const getCardClassName = (cardIndex: number) => {
        const isFlipping = flippingCard === cardIndex;
        const isFlying = flyingCards.includes(cardIndex);
        const isMySelection = localSelectedCard === cardIndex;
        const isHidden = hiddenCards.includes(cardIndex);
        const isSubmitting = submittingCard === cardIndex;
        const cardColor = getCardColor(cardIndex);

        if (isHidden) {
            return 'hidden';
        }

        let className = `cursor-pointer transition-all duration-200 transform ${cardColor}`;

        if (isSubmitting) {
            className += ' opacity-75 cursor-wait';
        } else if (hasSelected || isSelectionOver) {
            className += ' opacity-50 cursor-not-allowed';
        } else if (isFlying) {
            const direction = flyingDirections[cardIndex] || 'top';
            className += ` animate-fly-away-${direction}`;
        } else {
            className += ' hover:scale-105 hover:shadow-lg';
        }

        if (isFlipping) {
            className += ' animate-card-flip';
        }

        return className;
    };

    return (
        <div className="p-6 text-white">
            <div className="text-center mb-6">
                <div className="flex items-center justify-center gap-4 mb-4">
                    <div className="flex items-center gap-2">
                        <Clock className="w-5 h-5 text-yellow-500" />
                        <span className="text-lg font-semibold">
                            {timeLeft > 0 ? `${timeLeft}с` : 'Время вышло!'}
                        </span>
                    </div>
                    <Badge variant="outline" className="text-white">
                        {takenCards.length}/{playerTotal} выбрали
                    </Badge>
                </div>

                {/* Фиксированная высота для блока сообщений */}
                <div className="min-h-[120px] flex flex-col justify-end">
                    {!hasSelected && !isSelectionOver && (
                        <p className="text-gray-300 mb-4">
                            Выберите карточку с ролью. Кликните на карту, чтобы сразу её выбрать.
                        </p>
                    )}

                    {submittingCard !== null && (
                        <div className="bg-purple-900 border border-purple-700 rounded-lg p-3 mb-4">
                            <p className="text-purple-200">
                                ⏳ Выбираем карту #{submittingCard + 1}...
                            </p>
                        </div>
                    )}

                    {hasSelected && (
                        <div className="bg-green-900 border border-green-700 rounded-lg p-3 mb-4">
                            <p className="text-green-200">
                                ✓ Вы выбрали карточку #{(localSelectedCard ?? 0) + 1}
                            </p>
                            {localSelectedRole && (
                                <p className="text-green-300 font-semibold">
                                    {getRoleEmoji(localSelectedRole)} {getRoleDisplayName(localSelectedRole)}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </div>

            {/* Карточки */}
            <div className="grid grid-cols-4 md:grid-cols-6 lg:grid-cols-8 gap-4 mb-6">
                {availableRolesCount > 0 ? Array.from({ length: availableRolesCount }, (_, index) => {
                    const isTaken = takenCards.includes(index);
                    const isFlipping = flippingCard === index;
                    const isMySelection = localSelectedCard === index;
                    const isFlying = flyingCards.includes(index);
                    const isHidden = hiddenCards.includes(index);
                    const isSubmitting = submittingCard === index;

                    if (isHidden) {
                        return (
                            <div key={index} className="invisible">
                                {/* Пустое место для сохранения позиции в grid */}
                            </div>
                        );
                    }

                    return (
                        <Card
                            key={index}
                            className={getCardClassName(index)}
                            onClick={() => handleCardClick(index)}
                        >
                            <CardContent className="p-3 text-center">
                                <div className={`w-full h-24 rounded-lg flex items-center justify-center mb-2 relative overflow-hidden ${
                                    isMySelection ? 'bg-gradient-to-br from-yellow-800 to-yellow-900' : 'bg-gradient-to-br from-gray-800 to-gray-900'
                                }`}>
                                    {/* Задняя сторона карты */}
                                    {!isMySelection && (
                                        <div className="absolute inset-0 bg-gradient-to-br from-red-900 via-red-800 to-black flex items-center justify-center">
                                            <div className="text-center">
                                                <div className="text-3xl mb-1">
                                                    {isSubmitting ? '⏳' : '🎭'}
                                                </div>
                                                <div className="text-xs text-red-300 font-bold">
                                                    {isSubmitting ? 'ВЫБОР...' : 'МАФИЯ'}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    {/* Передняя сторона карты */}
                                    {isMySelection && localSelectedRole && (
                                        <div className="absolute inset-0 bg-gradient-to-br from-yellow-800 to-yellow-900 flex items-center justify-center">
                                            <div className="text-center">
                                                <div className="text-3xl mb-1">{getRoleEmoji(localSelectedRole)}</div>
                                                <div className="text-xs text-yellow-300 font-bold uppercase">
                                                    {getRoleDisplayName(localSelectedRole)}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    {/* Состояние во время полета */}
                                    {isFlying && (
                                        <div className="absolute inset-0 bg-gradient-to-br from-red-700 to-red-900 flex items-center justify-center">
                                            <span className="text-sm font-medium text-red-200">
                                                Взято!
                                            </span>
                                        </div>
                                    )}
                                </div>

                                <div className="text-sm font-medium">
                                    Карта #{index + 1}
                                </div>

                                {isMySelection && localSelectedRole && (
                                    <Badge className={`mt-1 text-xs ${getRoleColor(localSelectedRole)}`}>
                                        {getRoleEmoji(localSelectedRole)} {getRoleDisplayName(localSelectedRole)}
                                    </Badge>
                                )}

                                {isFlying && (
                                    <Badge variant="destructive" className="mt-1 text-xs">
                                        Улетает...
                                    </Badge>
                                )}

                                {isSubmitting && (
                                    <Badge variant="outline" className="mt-1 text-xs text-purple-400 border-purple-400">
                                        Выбираем...
                                    </Badge>
                                )}
                            </CardContent>
                        </Card>
                    );
                }) : (
                    <div className="col-span-full text-center text-gray-400">
                        Нет доступных карточек
                    </div>
                )}
            </div>

            {/* Кнопки управления */}
            <div className="flex justify-center gap-4">
                {hasSelected && onClose && (
                    <Button
                        onClick={onClose}
                        className="bg-gray-700 hover:bg-gray-600 px-8 py-2"
                        variant="outline"
                    >
                        Закрыть
                    </Button>
                )}
            </div>

            {/* Инструкция */}
            <div className="mt-6 p-4 bg-gray-800 rounded-lg">
                <h3 className="font-semibold mb-2">Как это работает:</h3>
                <ul className="text-sm text-gray-300 space-y-1">
                    <li>• Каждая карточка содержит одну роль</li>
                    <li>• Кликните на карточку, чтобы сразу её выбрать</li>
                    <li>• Карта перевернется только после подтверждения сервером</li>
                    <li>• Если не выберете в течение времени, роль будет назначена случайно</li>
                    <li>• После выбора всех ролей игра начнется с ночной фазы</li>
                </ul>
            </div>
        </div>
    );
}
