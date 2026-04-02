import { useState, useEffect, useRef } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Search, Send, MessageCircle, Users } from 'lucide-react';

interface User {
    id: number;
    name: string;
}

interface Message {
    id: number;
    message: string;
    created_at: string;
    from_me: boolean;
    user: User;
}

interface Conversation {
    partner: User;
    last_message: {
        id: number;
        message: string;
        created_at: string;
        from_me: boolean;
    };
    unread_count: number;
}

interface PrivateChatProps {
    currentUserId: number;
}

export function PrivateChat({ currentUserId }: PrivateChatProps) {
    const [conversations, setConversations] = useState<Conversation[]>([]);
    const [selectedConversation, setSelectedConversation] = useState<User | null>(null);
    const [messages, setMessages] = useState<Message[]>([]);
    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState<User[]>([]);
    const [isSearching, setIsSearching] = useState(false);
    const messagesEndRef = useRef<HTMLDivElement>(null);

    const { data: messageData, setData: setMessageData, post: postMessage, reset: resetMessage } = useForm({
        message: '',
        is_private: true,
        reply_to: 0,
    });

    // Загрузка списка диалогов
    useEffect(() => {
        loadConversations();
    }, []);

    // Автопрокрутка сообщений
    useEffect(() => {
        messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages]);

    // WebSocket подключение для приватных сообщений
    useEffect(() => {
        if ((window as any).Echo) {
            const channel = (window as any).Echo.private(`user.${currentUserId}.private`);
            
            if (channel) {
                channel.listen('PrivateMessageSent', (e: any) => {
                    if (e.message) {
                        // Обновляем список диалогов
                        loadConversations();
                        
                        // Если открыт диалог с отправителем, обновляем сообщения
                        if (selectedConversation && 
                            (e.message.user_id === selectedConversation.id || 
                             e.message.reply_to === selectedConversation.id)) {
                            loadConversationMessages(selectedConversation);
                        }
                    }
                });
            }

            return () => {
                if (channel) {
                    (window as any).Echo.leave(`user.${currentUserId}.private`);
                }
            };
        }
    }, [currentUserId, selectedConversation]);

    // Поиск пользователей с debounce
    useEffect(() => {
        if (searchQuery.length < 2) {
            setSearchResults([]);
            return;
        }

        const timeoutId = setTimeout(() => {
            searchUsers(searchQuery);
        }, 300);

        return () => clearTimeout(timeoutId);
    }, [searchQuery]);

    const loadConversations = async () => {
        try {
            const response = await fetch('/private-messages/conversations', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            
            if (response.ok) {
                const data = await response.json();
                setConversations(data.data || data.conversations);
            }
        } catch (error) {
            console.error('Error loading conversations:', error);
        }
    };

    const loadConversationMessages = async (partner: User) => {
        try {
            const response = await fetch(`/private-messages/conversation/${partner.id}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            
            if (response.ok) {
                const data = await response.json();
                setMessages(data.messages);
            }
        } catch (error) {
            console.error('Error loading messages:', error);
        }
    };

    const searchUsers = async (query: string) => {
        setIsSearching(true);
        try {
            const response = await fetch(`/private-messages/search-users?q=${encodeURIComponent(query)}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            
            if (response.ok) {
                const data = await response.json();
                setSearchResults(data.users);
            }
        } catch (error) {
            console.error('Error searching users:', error);
        } finally {
            setIsSearching(false);
        }
    };

    const selectConversation = (partner: User) => {
        setSelectedConversation(partner);
        setMessageData('reply_to', partner.id);
        loadConversationMessages(partner);
        setSearchQuery('');
        setSearchResults([]);
    };

    const handleSendMessage = (e: React.FormEvent) => {
        e.preventDefault();
        if (!messageData.message.trim() || !selectedConversation) return;

        postMessage('/private-messages/send', {
            onSuccess: () => {
                resetMessage();
                setMessageData('reply_to', selectedConversation.id);
                setMessageData('is_private', true);
                loadConversationMessages(selectedConversation);
                loadConversations();
            },
        });
    };

    const startNewConversation = (user: User) => {
        selectConversation(user);
    };

    const formatTime = (dateString: string) => {
        const date = new Date(dateString);
        const now = new Date();
        const diffInHours = (now.getTime() - date.getTime()) / (1000 * 60 * 60);

        if (diffInHours < 24) {
            return date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
        } else {
            return date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' });
        }
    };

    return (
        <div className="flex h-full bg-black">
            {/* Левая панель - список диалогов */}
            <div className="w-80 bg-gray-900 border-r border-red-800 flex flex-col">
                {/* Заголовок */}
                <div className="p-4 border-b border-red-800">
                    <h3 className="font-medium text-white flex items-center gap-2">
                        <MessageCircle className="w-5 h-5" />
                        Приватные сообщения
                    </h3>
                </div>

                {/* Поиск пользователей */}
                <div className="p-4 border-b border-red-800">
                    <div className="relative">
                        <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400" />
                        <Input
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Найти пользователя..."
                            className="pl-10 bg-gray-800 border-gray-700 text-white"
                        />
                    </div>
                    
                    {/* Результаты поиска */}
                    {searchResults.length > 0 && (
                        <div className="mt-2 max-h-40 overflow-y-auto">
                            {searchResults.map((user) => (
                                <div
                                    key={user.id}
                                    onClick={() => startNewConversation(user)}
                                    className="flex items-center gap-2 p-2 hover:bg-gray-800 rounded cursor-pointer"
                                >
                                    <Avatar className="w-8 h-8">
                                        <AvatarFallback className="bg-blue-600 text-white text-xs">
                                            {user.name.charAt(0).toUpperCase()}
                                        </AvatarFallback>
                                    </Avatar>
                                    <span className="text-sm text-gray-300">{user.name}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Список диалогов */}
                <ScrollArea className="flex-1">
                    {conversations.length === 0 ? (
                        <div className="p-4 text-center text-gray-400">
                            <Users className="w-8 h-8 mx-auto mb-2 opacity-50" />
                            <p className="text-sm">Нет активных диалогов</p>
                            <p className="text-xs mt-1">Найдите пользователя выше, чтобы начать переписку</p>
                        </div>
                    ) : (
                        conversations.map((conversation) => (
                            <div
                                key={conversation.partner.id}
                                onClick={() => selectConversation(conversation.partner)}
                                className={`p-4 border-b border-gray-800 cursor-pointer hover:bg-gray-800 transition-colors ${
                                    selectedConversation?.id === conversation.partner.id ? 'bg-gray-800' : ''
                                }`}
                            >
                                <div className="flex items-center gap-3">
                                    <Avatar className="w-10 h-10">
                                        <AvatarFallback className="bg-blue-600 text-white">
                                            {conversation.partner.name.charAt(0).toUpperCase()}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-center justify-between">
                                            <p className="font-medium text-white truncate">
                                                {conversation.partner.name}
                                            </p>
                                            <span className="text-xs text-gray-400">
                                                {formatTime(conversation.last_message.created_at)}
                                            </span>
                                        </div>
                                        <p className="text-sm text-gray-400 truncate">
                                            {conversation.last_message.from_me ? 'Вы: ' : ''}
                                            {conversation.last_message.message}
                                        </p>
                                    </div>
                                    {conversation.unread_count > 0 && (
                                        <div className="bg-red-600 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center">
                                            {conversation.unread_count}
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </ScrollArea>
            </div>

            {/* Правая панель - чат */}
            <div className="flex-1 flex flex-col">
                {selectedConversation ? (
                    <>
                        {/* Заголовок чата */}
                        <div className="p-4 border-b border-red-800 bg-gray-900">
                            <div className="flex items-center gap-3">
                                <Avatar className="w-8 h-8">
                                    <AvatarFallback className="bg-blue-600 text-white">
                                        {selectedConversation.name.charAt(0).toUpperCase()}
                                    </AvatarFallback>
                                </Avatar>
                                <h4 className="font-medium text-white">{selectedConversation.name}</h4>
                            </div>
                        </div>

                        {/* Сообщения */}
                        <ScrollArea className="flex-1 p-4">
                            <div className="space-y-4">
                                {messages.map((message) => (
                                    <div
                                        key={message.id}
                                        className={`flex ${message.from_me ? 'justify-end' : 'justify-start'}`}
                                    >
                                        <div
                                            className={`max-w-xs lg:max-w-md px-4 py-2 rounded-lg ${
                                                message.from_me
                                                    ? 'bg-blue-600 text-white'
                                                    : 'bg-gray-700 text-gray-100'
                                            }`}
                                        >
                                            <p className="text-sm">{message.message}</p>
                                            <p className="text-xs mt-1 opacity-70">
                                                {formatTime(message.created_at)}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                                <div ref={messagesEndRef} />
                            </div>
                        </ScrollArea>

                        {/* Поле ввода */}
                        <div className="p-4 border-t border-red-800 bg-gray-900">
                            <form onSubmit={handleSendMessage} className="flex gap-2">
                                <Input
                                    value={messageData.message}
                                    onChange={(e) => setMessageData('message', e.target.value)}
                                    placeholder={`Сообщение для ${selectedConversation.name}...`}
                                    className="flex-1 bg-gray-800 border-gray-700 text-white"
                                />
                                <Button
                                    type="submit"
                                    disabled={!messageData.message.trim()}
                                    className="bg-blue-600 hover:bg-blue-700"
                                >
                                    <Send className="w-4 h-4" />
                                </Button>
                            </form>
                        </div>
                    </>
                ) : (
                    <div className="flex-1 flex items-center justify-center text-gray-400">
                        <div className="text-center">
                            <MessageCircle className="w-16 h-16 mx-auto mb-4 opacity-50" />
                            <p className="text-lg font-medium">Выберите диалог</p>
                            <p className="text-sm mt-1">Выберите диалог из списка или найдите пользователя для начала переписки</p>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
} 