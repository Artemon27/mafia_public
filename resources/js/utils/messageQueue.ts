import { router } from '@inertiajs/react';

interface QueuedMessage {
    url: string;
    data: {
        message: string;
        is_private: boolean;
        reply_to: number | null;
    };
    timestamp: number;
}

class MessageQueue {
    private queue: QueuedMessage[] = [];
    private isProcessing: boolean = false;
    private minDelay: number = 500; // минимальная задержка между сообщениями (мс)
    private maxQueueSize: number = 10; // максимальный размер очереди
    private floodProtectionWindow: number = 5000; // окно для подсчета флуда (5 секунд)
    private maxMessagesPerWindow: number = 10; // максимум сообщений за окно
    private messageTimes: number[] = []; // времена отправки сообщений для защиты от флуда

    /**
     * Проверка на флуд
     */
    private isFlooding(): boolean {
        const now = Date.now();
        
        // Удаляем старые записи вне окна
        this.messageTimes = this.messageTimes.filter(
            time => now - time < this.floodProtectionWindow
        );

        // Проверяем, не превышено ли количество сообщений
        return this.messageTimes.length >= this.maxMessagesPerWindow;
    }

    /**
     * Добавление сообщения в очередь
     */
    public enqueue(url: string, data: QueuedMessage['data']): boolean {
        // Проверка на флуд
        if (this.isFlooding()) {
            console.warn('Флуд защита: слишком много сообщений. Попробуйте позже.');
            return false;
        }

        // Проверка размера очереди
        if (this.queue.length >= this.maxQueueSize) {
            console.warn('Очередь сообщений переполнена. Дождитесь отправки предыдущих сообщений.');
            return false;
        }

        const message: QueuedMessage = {
            url,
            data,
            timestamp: Date.now()
        };

        this.queue.push(message);
        this.processQueue();
        
        return true;
    }

    /**
     * Обработка очереди
     */
    private async processQueue() {
        if (this.isProcessing || this.queue.length === 0) {
            return;
        }

        this.isProcessing = true;

        while (this.queue.length > 0) {
            const message = this.queue.shift();
            
            if (!message) {
                break;
            }

            // Записываем время отправки для защиты от флуда
            this.messageTimes.push(Date.now());

            try {
                // Отправляем сообщение
                await this.sendMessage(message);
                
                // Задержка перед следующим сообщением
                if (this.queue.length > 0) {
                    await this.delay(this.minDelay);
                }
            } catch (error) {
                console.error('Ошибка отправки сообщения:', error);
                // В случае ошибки продолжаем обработку очереди
            }
        }

        this.isProcessing = false;
    }

    /**
     * Отправка сообщения через Inertia
     */
    private sendMessage(message: QueuedMessage): Promise<void> {
        return new Promise((resolve, reject) => {
            router.post(message.url, message.data, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    resolve();
                },
                onError: (errors) => {
                    console.error('Ошибка при отправке сообщения:', errors);
                    reject(errors);
                },
                onFinish: () => {
                    // Вызывается в любом случае
                }
            });
        });
    }

    /**
     * Задержка
     */
    private delay(ms: number): Promise<void> {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    /**
     * Получение размера очереди
     */
    public getQueueSize(): number {
        return this.queue.length;
    }

    /**
     * Очистка очереди (например, при выходе из игры)
     */
    public clear(): void {
        this.queue = [];
        this.isProcessing = false;
    }
}

// Singleton instance
export const messageQueue = new MessageQueue();

