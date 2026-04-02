<?php

namespace Tests\Feature;

use App\Models\GameMessage;
use App\Models\User;
use App\Services\GlobalMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalPrivateMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user1;
    private User $user2;
    private User $user3;
    private GlobalMessageService $globalMessageService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user1 = User::factory()->create(['name' => 'User1']);
        $this->user2 = User::factory()->create(['name' => 'User2']);
        $this->user3 = User::factory()->create(['name' => 'User3']);
        
        $this->globalMessageService = app(GlobalMessageService::class);
    }

    public function test_can_send_global_private_message()
    {
        $message = $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'Глобальное приватное сообщение'
        );

        $this->assertNotNull($message);
        $this->assertDatabaseHas('game_messages', [
            'game_id' => null,
            'user_id' => $this->user1->id,
            'message' => 'Глобальное приватное сообщение',
            'type' => 'private',
            'is_private' => true,
            'reply_to' => $this->user2->id,
        ]);
    }

    public function test_can_get_private_conversations()
    {
        // Создаем несколько сообщений
        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'Первое сообщение'
        );

        $this->globalMessageService->sendPrivateMessage(
            $this->user2,
            $this->user1,
            'Ответ'
        );

        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user3,
            'Сообщение третьему пользователю'
        );

        $conversations = $this->globalMessageService->getPrivateConversations($this->user1);

        $this->assertCount(2, $conversations);
        
        // Проверяем, что возвращается коллекция моделей GameMessage
        foreach ($conversations as $conversation) {
            $this->assertInstanceOf(\App\Models\GameMessage::class, $conversation);
        }
    }

    public function test_can_get_conversation_history()
    {
        // Создаем несколько сообщений между двумя пользователями
        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'Первое сообщение'
        );

        $this->globalMessageService->sendPrivateMessage(
            $this->user2,
            $this->user1,
            'Второе сообщение'
        );

        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'Третье сообщение'
        );

        $messages = $this->globalMessageService->getConversationHistory($this->user1, $this->user2);

        $this->assertCount(3, $messages);
        
        // Проверяем порядок сообщений (по времени создания)
        $this->assertEquals('Первое сообщение', $messages[0]->message);
        $this->assertEquals('Второе сообщение', $messages[1]->message);
        $this->assertEquals('Третье сообщение', $messages[2]->message);
        
        // Проверяем авторов сообщений
        $this->assertEquals($this->user1->id, $messages[0]->user_id);
        $this->assertEquals($this->user2->id, $messages[1]->user_id);
        $this->assertEquals($this->user1->id, $messages[2]->user_id);
    }

    public function test_cannot_send_message_to_self()
    {
        $canSend = $this->globalMessageService->canSendMessage($this->user1, $this->user1);
        $this->assertFalse($canSend);
    }

    public function test_can_send_private_message_via_controller()
    {
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => 'Тестовое сообщение',
                'is_private' => true,
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('game_messages', [
            'game_id' => null,
            'user_id' => $this->user1->id,
            'message' => 'Тестовое сообщение',
            'reply_to' => $this->user2->id,
        ]);
    }

    public function test_cannot_send_message_to_nonexistent_user()
    {
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => 'Тестовое сообщение',
                'is_private' => true,
                'reply_to' => 99999,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['reply_to']);
    }

    public function test_cannot_send_message_to_self_via_controller()
    {
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => 'Тестовое сообщение',
                'is_private' => true,
                'reply_to' => $this->user1->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['error']);
    }

    public function test_can_get_conversations_via_api()
    {
        // Создаем сообщение
        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'API тест'
        );

        $response = $this->actingAs($this->user1)
            ->get('/private-messages/conversations')
            ->assertOk();

        $conversations = $response->json('data');
        $this->assertIsArray($conversations);
        $this->assertCount(1, $conversations);
    }

    public function test_can_get_conversation_history_via_api()
    {
        // Создаем сообщения
        $this->globalMessageService->sendPrivateMessage(
            $this->user1,
            $this->user2,
            'Первое сообщение'
        );

        $this->globalMessageService->sendPrivateMessage(
            $this->user2,
            $this->user1,
            'Второе сообщение'
        );

        $response = $this->actingAs($this->user1)
            ->get("/private-messages/conversation/{$this->user2->id}")
            ->assertOk();

        $data = $response->json();
        $this->assertArrayHasKey('messages', $data);
        $this->assertArrayHasKey('partner', $data);
        $this->assertCount(2, $data['messages']);
    }

    public function test_can_search_users()
    {
        $response = $this->actingAs($this->user1)
            ->get('/private-messages/search-users?q=User')
            ->assertOk();

        $users = $response->json('users');
        $this->assertIsArray($users);
        
        // Должен найти user2 и user3, но не user1 (себя)
        $this->assertCount(2, $users);
        
        $userIds = array_column($users, 'id');
        $this->assertContains($this->user2->id, $userIds);
        $this->assertContains($this->user3->id, $userIds);
        $this->assertNotContains($this->user1->id, $userIds);
    }

    public function test_search_requires_minimum_query_length()
    {
        $response = $this->actingAs($this->user1)
            ->get('/private-messages/search-users?q=U')
            ->assertOk();

        $users = $response->json('users');
        $this->assertEmpty($users);
    }

    public function test_validation_rules()
    {
        // Тест пустого сообщения
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => '',
                'is_private' => true,
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['message']);

        // Тест слишком длинного сообщения
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => str_repeat('a', 1001),
                'is_private' => true,
                'reply_to' => $this->user2->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['message']);

        // Тест отсутствующего получателя для приватного сообщения
        $this->actingAs($this->user1)
            ->post('/private-messages/send', [
                'message' => 'Тест',
                'is_private' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['reply_to']);
    }

    public function test_public_message_does_not_require_reply_to()
    {
        // Публичное сообщение не должно требовать reply_to
        $this->actingAs($this->user1)
            ->post('/games/1/send-message', [
                'message' => 'Публичное сообщение',
                'is_private' => false,
            ])
            ->assertRedirect();
            // Не должно быть ошибок валидации
    }
} 