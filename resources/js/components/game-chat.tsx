import React, { useState, useEffect, useRef } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import { useMessageQueueStatus } from '@/hooks/useMessageQueueStatus';

import { Lock, Send, MessageCircle, X, Loader2 } from 'lucide-react';

interface User {
    id: number;
    name: string;
}

interface Message {
    id: number;
    message: string;
    type?: string;
    is_private?: boolean;
    reply_to?: number;
    user?: {
        id: number;
        name: string;
    };
    target_user?: {
        id: number;
        name: string;
    };
}

interface GameChatProps {
    messages: Message[];
    players?: User[];
    onlineUsers?: User[];
    currentUserId?: number;
    onSendMessage: (message: string, isPrivate?: boolean, replyTo?: number) => boolean | void;
    disabled?: boolean;
    placeholder?: string;
    highlightMentions?: (text: string) => string;
    children?: React.ReactNode;
    onUserDoubleClick?: (user: User) => void;
    selectedUser?: User | null;
}

export function GameChat({
    messages,
    players = [],
    onlineUsers = [],
    currentUserId,
    onSendMessage,
    disabled = false,
    placeholder = "Введите сообщение",
    highlightMentions,
    children,
    onUserDoubleClick,
    selectedUser
}: GameChatProps) {
    const [autoScroll, setAutoScroll] = useState(true);
    const [isPrivate, setIsPrivate] = useState(false);
    const [mentionedUser, setMentionedUser] = useState<User | null>(null);
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [suggestions, setSuggestions] = useState<User[]>([]);
    const [cursorPosition, setCursorPosition] = useState(0);
    const [floodWarning, setFloodWarning] = useState(false);
    const chatEndRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const { queueSize, isSending } = useMessageQueueStatus();
    
    const { data, setData, reset } = useForm({
        message: '',
    });

    // Получаем список пользователей для автокомплита
    const getAvailableUsers = () => {
        const currentUserIds = new Set([currentUserId]);
        
        // Сначала игроки из текущей игры
        const gamePlayers = players.filter(player => !currentUserIds.has(player.id));
        
        // Потом остальные онлайн пользователи (если они переданы)
        const otherOnlineUsers = onlineUsers.length > 0 
            ? onlineUsers.filter(user => 
                !currentUserIds.has(user.id) && 
                !players.some(player => player.id === user.id)
            )
            : [];
        
        return [...gamePlayers, ...otherOnlineUsers];
    };

    // Автопрокрутка чата
    useEffect(() => {
        if (autoScroll) {
            chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [messages, autoScroll]);

    // Обработка внешнего выбора пользователя
    useEffect(() => {
        if (selectedUser && selectedUser.id !== currentUserId) {
            setMentionedUser(selectedUser);
            setIsPrivate(false); // Личное сообщение (не приватное)
            inputRef.current?.focus();
        }
    }, [selectedUser, currentUserId]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (disabled) return;
        if (!data.message.trim()) return;

        let messageToSend = data.message;
        let replyToId = undefined;

        if (isPrivate) {
            // Приватное сообщение
            if (mentionedUser) {
                // Если выбран пользователь из автокомплита, убираем @username из текста
                messageToSend = data.message.replace(new RegExp(`@${mentionedUser.name}\\b`, 'g'), '').trim();
                replyToId = mentionedUser.id;
            } else {
                // Приватное сообщение без выбранного получателя - не отправляем
                return;
            }
        } else {
            // Публичное сообщение
            if (mentionedUser) {
                // Если выбран пользователь из автокомплита, добавляем @username в начало для публичного упоминания
                if (!data.message.includes(`@${mentionedUser.name}`)) {
                    messageToSend = data.message.replace(new RegExp(`@${mentionedUser.name}\\b`, 'g'), '').trim();
                }
                replyToId = mentionedUser.id;
            } else {
                // Проверяем, есть ли ручное упоминание в тексте
                const mentionMatch = data.message.match(/@(\w+)/);
                if (mentionMatch) {
                    const [, username] = mentionMatch;
                    const user = getAvailableUsers().find(u => u.name === username);
                    if (user) {
                        replyToId = user.id; // Указываем получателя, но @username остается в тексте
                    }
                }
            }
        }

        // Вызываем callback для отправки сообщения
        const success = onSendMessage(messageToSend, isPrivate, replyToId);
        
        // Очищаем только поле сообщения если отправка успешна
        if (success !== false) {
            setData('message', '');
            setShowSuggestions(false);
            setFloodWarning(false);
        } else {
            // Показываем предупреждение о флуде
            setFloodWarning(true);
            setTimeout(() => setFloodWarning(false), 3000);
        }
    };

    const defaultHighlightMentions = (text: string) => text;

    // Функция для определения видимости сообщения
    const isMessageVisible = (message: Message) => {
        if (!message.is_private) return true;
        
        // Приватное сообщение видно только отправителю и получателю
        return message.user?.id === currentUserId || message.reply_to === currentUserId;
    };

    // Функция для обработки автокомплита при вводе @
    const handleInputChange = (value: string) => {
        setData('message', value);
        
        // Проверяем, есть ли @ в сообщении для автокомплита
        const atIndex = value.lastIndexOf('@');
        if (atIndex !== -1) {
            const query = value.slice(atIndex + 1);
            const availableUsers = getAvailableUsers();
            
            if (query.length === 0) {
                // Показываем всех доступных пользователей
                setSuggestions(availableUsers.slice(0, 5));
                setShowSuggestions(true);
            } else {
                // Фильтруем по запросу
                const filtered = availableUsers.filter(user => 
                    user.name.toLowerCase().startsWith(query.toLowerCase())
                ).slice(0, 5);
                setSuggestions(filtered);
                setShowSuggestions(filtered.length > 0);
            }
        } else {
            setShowSuggestions(false);
            // При ручном вводе НЕ переключаем в приватный режим автоматически
            // Пользователь должен сам выбрать из автокомплита или поставить галочку
        }
    };

    // Функция для выбора пользователя из автокомплита
    const selectUser = (user: User) => {
        const currentMessage = data.message;
        const atIndex = currentMessage.lastIndexOf('@');
        const beforeAt = currentMessage.slice(0, atIndex);
        const afterAt = currentMessage.slice(atIndex).replace(/@\w*/, '');
        
        // Убираем @username из сообщения, но НЕ делаем автоматически приватным
        setData('message', (beforeAt + afterAt).trim());
        setMentionedUser(user);
        // Убираем автоматическую активацию приватного режима
        // setIsPrivate(true); 
        setShowSuggestions(false);
        inputRef.current?.focus();
    };

    // Функция для отмены выбора пользователя
    const clearMentionedUser = () => {
        setMentionedUser(null);
        inputRef.current?.focus();
    };

    // Функция для выбора пользователя для личного сообщения (одинарный клик)
    const handleUserClick = (user: { id: number; name: string }) => {
        if (user.id === currentUserId) return; // Не выбираем самого себя
        
        const foundUser = getAvailableUsers().find(u => u.id === user.id);
        if (foundUser) {
            setMentionedUser(foundUser);
            setIsPrivate(false); // Личное сообщение (не приватное)
            inputRef.current?.focus();
        }
    };

    // Функция для выбора пользователя для приватного сообщения (двойной клик)
    const handleUserDoubleClick = (user: { id: number; name: string }) => {
        if (user.id === currentUserId) return; // Не выбираем самого себя
        
        const foundUser = getAvailableUsers().find(u => u.id === user.id);
        if (foundUser) {
            setMentionedUser(foundUser);
            setIsPrivate(true); // Приватное сообщение
            inputRef.current?.focus();
        }
    };

    // Функция для обработки двойного клика из внешних компонентов (например, из списка игроков)
    const handleExternalUserDoubleClick = (user: User) => {
        if (user.id === currentUserId) return; // Не выбираем самого себя
        
        setMentionedUser(user);
        setIsPrivate(false); // Личное сообщение (не приватное)
        inputRef.current?.focus();
        
        // Вызываем колбэк если он передан
        if (onUserDoubleClick) {
            onUserDoubleClick(user);
        }
    };

    // Функция доступна через пропс onUserDoubleClick

    return (
        <div className="flex-1 bg-black flex flex-col">
            {/* Chat Messages */}
            <div className="flex-1 overflow-y-auto p-4 space-y-2">
                {messages?.filter(isMessageVisible).map((message) => (
                    <div key={message.id} className="flex gap-2">
                        {message.type === 'system' ? (
                            <div className="text-yellow-400 font-medium text-sm w-full text-center bg-gray-700 p-2 rounded">
                                {message.message}
                            </div>
                        ) : (
                            <div className={`flex gap-2 w-full ${
                                message.is_private 
                                    ? 'bg-blue-900/20 p-2 rounded border-l-4 border-blue-500' 
                                    : message.target_user && (message.target_user.id === currentUserId || message.user?.id === currentUserId)
                                    ? 'bg-green-900/20 p-2 rounded border-l-2 border-green-500'
                                    : ''
                            }`}>
                                {message.is_private && (
                                    <Lock className="w-4 h-4 text-blue-400 mt-1 flex-shrink-0" />
                                )}
                                {!message.is_private && message.target_user && (message.target_user.id === currentUserId || message.user?.id === currentUserId) && (
                                    <MessageCircle className="w-4 h-4 text-green-400 mt-1 flex-shrink-0" />
                                )}
                                <div className="flex-1">
                                    {message.is_private ? (
                                        // Приватное сообщение: "отправитель → получатель: сообщение [Приватно]"
                                        <div className="text-blue-300">
                                            <span 
                                                className={`font-medium text-blue-400 ${
                                                    message.user?.id !== currentUserId ? 'cursor-pointer hover:text-blue-300' : ''
                                                }`}
                                                onClick={() => message.user && message.user.id !== currentUserId && handleUserClick(message.user)}
                                                onDoubleClick={() => message.user && message.user.id !== currentUserId && handleUserDoubleClick(message.user)}
                                                title={message.user?.id !== currentUserId ? 'Клик - личное сообщение, двойной клик - приватное' : ''}
                                            >
                                                {message.user?.name || 'Система'}
                                            </span>
                                            {message.target_user && (
                                                <>
                                                    <span className="mx-1 text-blue-400">→</span>
                                                    <span 
                                                        className={`font-medium text-blue-400 ${
                                                            message.target_user.id !== currentUserId ? 'cursor-pointer hover:text-blue-300' : ''
                                                        }`}
                                                        onClick={() => message.target_user && message.target_user.id !== currentUserId && handleUserClick(message.target_user)}
                                                        onDoubleClick={() => message.target_user && message.target_user.id !== currentUserId && handleUserDoubleClick(message.target_user)}
                                                        title={message.target_user.id !== currentUserId ? 'Клик - личное сообщение, двойной клик - приватное' : ''}
                                                    >
                                                        {message.target_user.name}
                                                    </span>
                                                    <span className="text-blue-300">: </span>
                                                </>
                                            )}
                                            <span
                                                dangerouslySetInnerHTML={{
                                                    __html: (highlightMentions || defaultHighlightMentions)(message.message)
                                                }}
                                            />
                                            <span className="text-xs bg-blue-900/50 px-2 py-0.5 rounded ml-2">
                                                [Приватно]
                                            </span>
                                        </div>
                                    ) : message.target_user ? (
                                        // Личное сообщение: "отправитель → получатель: сообщение" (без подсветки)
                                        <div className="text-gray-300">
                                            <span 
                                                className={`font-medium text-blue-400 ${
                                                    message.user?.id !== currentUserId ? 'cursor-pointer hover:text-blue-300' : ''
                                                }`}
                                                onClick={() => message.user && message.user.id !== currentUserId && handleUserClick(message.user)}
                                                onDoubleClick={() => message.user && message.user.id !== currentUserId && handleUserDoubleClick(message.user)}
                                                title={message.user?.id !== currentUserId ? 'Клик - личное сообщение, двойной клик - приватное' : ''}
                                            >
                                                {message.user?.name || 'Система'}
                                            </span>
                                            <span className="text-gray-400 mx-1">→</span>
                                            <span 
                                                className={`font-medium text-green-400 ${
                                                    message.target_user.id !== currentUserId ? 'cursor-pointer hover:text-green-300' : ''
                                                }`}
                                                onClick={() => message.target_user && message.target_user.id !== currentUserId && handleUserClick(message.target_user)}
                                                onDoubleClick={() => message.target_user && message.target_user.id !== currentUserId && handleUserDoubleClick(message.target_user)}
                                                title={message.target_user.id !== currentUserId ? 'Клик - личное сообщение, двойной клик - приватное' : ''}
                                            >
                                                {message.target_user.name}
                                            </span>
                                            <span className="text-gray-400">: </span>
                                            <span
                                                dangerouslySetInnerHTML={{
                                                    __html: (highlightMentions || defaultHighlightMentions)(message.message)
                                                }}
                                            />
                                        </div>
                                    ) : (
                                        // Обычное сообщение: "ник: сообщение"
                                        <div className="text-gray-300">
                                            <span 
                                                className={`font-medium text-blue-400 ${
                                                    message.user?.id !== currentUserId ? 'cursor-pointer hover:text-blue-300' : ''
                                                }`}
                                                onClick={() => message.user && message.user.id !== currentUserId && handleUserClick(message.user)}
                                                onDoubleClick={() => message.user && message.user.id !== currentUserId && handleUserDoubleClick(message.user)}
                                                title={message.user?.id !== currentUserId ? 'Клик - личное сообщение, двойной клик - приватное' : ''}
                                            >
                                                {message.user?.name || 'Система'}
                                            </span>
                                            <span className="text-gray-400">: </span>
                                            <span
                                                dangerouslySetInnerHTML={{
                                                    __html: (highlightMentions || defaultHighlightMentions)(message.message)
                                                }}
                                            />
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                ))}
                <div ref={chatEndRef} />
            </div>

            {/* Дополнительные элементы */}
            {children}

            {/* Chat Input */}
            <div className="p-4 border-t border-red-800">
                <form onSubmit={handleSubmit} className="space-y-3">
                    {/* Предупреждение о флуде */}
                    {floodWarning && (
                        <div className="flex items-center gap-2 text-sm bg-red-900/30 p-2 rounded border border-red-700">
                            <span className="text-red-300">
                                ⚠️ Слишком много сообщений! Подождите немного перед отправкой следующего.
                            </span>
                        </div>
                    )}
                    
                    {/* Индикатор очереди сообщений */}
                    {isSending && queueSize > 0 && (
                        <div className="flex items-center gap-2 text-sm bg-blue-900/30 p-2 rounded border border-blue-700">
                            <Loader2 className="w-4 h-4 animate-spin text-blue-400" />
                            <span className="text-blue-300">
                                Отправка сообщений... ({queueSize} в очереди)
                            </span>
                        </div>
                    )}
                    
                    {/* Контролы приватности */}
                    <div className="flex items-center gap-4">
                        <div className="flex items-center space-x-2">
                            <Checkbox
                                id="private"
                                checked={isPrivate}
                                onCheckedChange={(checked) => setIsPrivate(!!checked)}
                                className="border-blue-700 data-[state=checked]:bg-blue-700"
                            />
                            <label htmlFor="private" className="text-sm text-gray-300 cursor-pointer flex items-center gap-1">
                                <Lock className="w-3 h-3" />
                                Приватное сообщение
                            </label>
                        </div>

                        <div className="flex items-center space-x-2">
                            <Checkbox
                                id="autoscroll"
                                checked={!autoScroll}
                                onCheckedChange={(checked) => setAutoScroll(!checked)}
                                className="border-red-700 data-[state=checked]:bg-red-700"
                            />
                            <label htmlFor="autoscroll" className="text-sm text-gray-300 cursor-pointer">
                                Остановить прокрутку
                            </label>
                        </div>
                    </div>

                    {/* Показываем получателя для сообщения */}
                    {mentionedUser && (
                        <div className="flex items-center gap-2 text-sm bg-gray-800 p-2 rounded">
                            <span className="text-gray-400">
                                {isPrivate ? 'Приватное сообщение' : 'Сообщение'} для:
                            </span>
                            <span className="text-blue-400 font-medium">@{mentionedUser.name}</span>
                            <button
                                type="button"
                                onClick={clearMentionedUser}
                                className="text-gray-400 hover:text-red-400 ml-1"
                                title="Отменить выбор пользователя"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                    )}

                    {/* Поле ввода сообщения */}
                    <div className="relative">
                        <div className="flex gap-2">
                            <Input
                                ref={inputRef}
                                value={data.message}
                                onChange={(e) => handleInputChange(e.target.value)}
                                placeholder={
                                    isPrivate && mentionedUser
                                        ? `Приватное сообщение для @${mentionedUser.name}...` 
                                        : mentionedUser
                                        ? `Сообщение для @${mentionedUser.name}...`
                                        : `${placeholder} (используйте @ для упоминания)`
                                }
                                className={`flex-1 bg-gray-900 text-white ${
                                    isPrivate 
                                        ? 'border-blue-700 focus:border-blue-500' 
                                        : 'border-red-800 focus:border-red-600'
                                }`}
                                disabled={disabled}
                            />
                            <Button
                                type="submit"
                                className={`${
                                    isPrivate 
                                        ? 'bg-blue-700 hover:bg-blue-800' 
                                        : 'bg-red-700 hover:bg-red-800'
                                }`}
                                disabled={disabled || (isPrivate && !mentionedUser) || !data.message.trim()}
                                title={isSending ? `Сообщений в очереди: ${queueSize}` : 'Отправить сообщение'}
                            >
                                {isSending ? (
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                ) : (
                                    <Send className="w-4 h-4" />
                                )}
                            </Button>
                        </div>
                        
                        {/* Автокомплит для упоминаний */}
                        {showSuggestions && suggestions.length > 0 && (
                            <div className="absolute bottom-full mb-1 w-full bg-gray-800 border border-gray-600 rounded shadow-lg z-10">
                                {suggestions.map((user) => (
                                    <div
                                        key={user.id}
                                        onClick={() => selectUser(user)}
                                        className="px-3 py-2 hover:bg-gray-700 cursor-pointer flex items-center gap-2"
                                    >
                                        <span className="text-blue-400">@</span>
                                        <span className="text-white">{user.name}</span>
                                        {players.some(p => p.id === user.id) && (
                                            <span className="text-xs text-green-400">(в игре)</span>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </form>
            </div>
        </div>
    );
}
