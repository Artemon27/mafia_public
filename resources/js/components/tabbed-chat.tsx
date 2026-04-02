import { useState } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { GameChat } from '@/components/game-chat';
import { PrivateChat } from '@/components/private-chat';
import { MessageCircle, Users } from 'lucide-react';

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

interface User {
    id: number;
    name: string;
}

interface TabbedChatProps {
    // Game chat props
    messages?: Message[];
    players?: User[];
    currentUserId: number;
    onSendMessage?: (message: string, isPrivate?: boolean, replyTo?: number) => boolean | void;
    disabled?: boolean;
    placeholder?: string;
    highlightMentions?: (text: string) => string;
    children?: React.ReactNode;
    
    // Private chat props
    privateMessageCount?: number;
}

export function TabbedChat({
    messages = [],
    players = [],
    currentUserId,
    onSendMessage,
    disabled = false,
    placeholder = "Введите сообщение",
    highlightMentions,
    children,
    privateMessageCount = 0
}: TabbedChatProps) {
    const [activeTab, setActiveTab] = useState('game');

    return (
        <Tabs value={activeTab} onValueChange={setActiveTab} className="flex-1 flex flex-col">
            <TabsList className="grid w-full grid-cols-2 bg-gray-800 border-red-800">
                <TabsTrigger 
                    value="game" 
                    className="data-[state=active]:bg-red-700 data-[state=active]:text-white flex items-center gap-2"
                >
                    <Users className="w-4 h-4" />
                    Игровой чат
                </TabsTrigger>
                <TabsTrigger 
                    value="private" 
                    className="data-[state=active]:bg-blue-700 data-[state=active]:text-white flex items-center gap-2"
                >
                    <MessageCircle className="w-4 h-4" />
                    Приватные сообщения
                    {privateMessageCount > 0 && (
                        <Badge variant="destructive" className="ml-1 text-xs h-5 w-5 p-0 flex items-center justify-center">
                            {privateMessageCount > 99 ? '99+' : privateMessageCount}
                        </Badge>
                    )}
                </TabsTrigger>
            </TabsList>
            
            <TabsContent value="game" className="flex-1 flex flex-col mt-0">
                {onSendMessage ? (
                    <GameChat
                        messages={messages}
                        players={players}
                        currentUserId={currentUserId}
                        onSendMessage={onSendMessage}
                        disabled={disabled}
                        placeholder={placeholder}
                        highlightMentions={highlightMentions}
                    >
                        {children}
                    </GameChat>
                ) : (
                    <div className="flex-1 flex items-center justify-center text-gray-400">
                        <div className="text-center">
                            <Users className="w-16 h-16 mx-auto mb-4 opacity-50" />
                            <p>Игровой чат недоступен</p>
                        </div>
                    </div>
                )}
            </TabsContent>
            
            <TabsContent value="private" className="flex-1 flex flex-col mt-0">
                <PrivateChat currentUserId={currentUserId} />
            </TabsContent>
        </Tabs>
    );
} 