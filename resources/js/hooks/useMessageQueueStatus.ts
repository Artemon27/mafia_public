import { useState, useEffect } from 'react';
import { messageQueue } from '@/utils/messageQueue';

/**
 * Хук для отслеживания состояния очереди сообщений
 * Возвращает размер очереди и флаг отправки
 */
export function useMessageQueueStatus() {
    const [queueSize, setQueueSize] = useState(0);
    const [isSending, setIsSending] = useState(false);

    useEffect(() => {
        // Проверяем статус очереди каждые 100ms
        const interval = setInterval(() => {
            const size = messageQueue.getQueueSize();
            setQueueSize(size);
            setIsSending(size > 0);
        }, 100);

        return () => clearInterval(interval);
    }, []);

    return { queueSize, isSending };
}

