<?php

namespace Tests;

use AdminPanel\Endpoints\MailingController;
use AdminPanel\Model\Settings;
use AdminPanel\Service\Mailings;
use AdminPanel\Service\MailingTask;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PDO;
use Tests\Support\DatabaseTestCase;

final class MailingTest extends DatabaseTestCase
{
    private MailingController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::saveOnly(['api_key' => '123:test', 'bot_username' => 'test_bot']);
        $this->controller = new MailingController();
    }

    private function chats(int $count): void
    {
        $ids = implode('),(', range(1, $count));
        $this->pdo->exec("INSERT INTO user (id) VALUES ($ids)");
        $this->pdo->exec("INSERT INTO chat (id, type) SELECT id, 'private' FROM user");
    }

    private function body(Response $response, int $status = 200): array
    {
        self::assertSame($status, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        if ($status >= 400) {
            self::assertSame('error', $data['type']);
            self::assertNotEmpty($data['message']);
        }
        return $data;
    }

    private function create(mixed $message, int $status = 200): array
    {
        $request = new ServerRequest('POST', '/mailings', [], json_encode(['message' => $message]));
        return $this->body($this->controller->create($request, new Response()), $status);
    }

    private function cancel(int $id, int $status = 200): array
    {
        $request = (new ServerRequest('POST', "/mailings/$id/cancel"))->withQueryParams(['id' => (string) $id]);
        return $this->body($this->controller->cancel($request, new Response()), $status);
    }

    private function all(): array
    {
        return $this->body($this->controller->get(new ServerRequest('GET', '/mailings'), new Response()));
    }

    public function testMessageValidationAndEmptySnapshotRollback(): void
    {
        $this->create('Привіт', 422);
        self::assertFalse($this->pdo->inTransaction());
        $this->chats(1);
        foreach ([null, [], 1, '', " \n", str_repeat('і', 4097)] as $invalid) {
            $this->create($invalid, 422);
        }
        $this->body($this->controller->create(new ServerRequest('POST', '/mailings', [], '{'), new Response()), 422);
        self::assertSame([], $this->all());
        $this->create('0');
        $this->create(str_repeat('⭐', 4096));
        self::assertCount(2, $this->all());
        self::assertSame([], $this->telegram->requests);
    }

    public function testPlaceholdersAreReplacedSafelyForEachBuyer(): void
    {
        $this->chats(2);
        $this->pdo->exec("UPDATE user SET first_name = '<b>{USER_TELEGRAM_ID} & Co' WHERE id = 1");
        $this->create(str_repeat('a', 4090) . '{NAME}', 422);
        $this->create('<i>{NAME}</i>, {USER_TELEGRAM_ID}');
        $task = new MailingTask();
        while ($task->run());
        self::assertSame(
            ['<i>&lt;b&gt;{USER_TELEGRAM_ID} &amp; Co</i>, 1', '<i></i>, 2'],
            array_column(array_column($this->telegram->requests, 'params'), 'text')
        );
    }

    public function testSnapshotHistoryAndCancellation(): void
    {
        $this->chats(1);
        $this->pdo->exec('INSERT INTO user (id, is_bot) VALUES (2, 0), (3, 1), (4, 0)');
        $this->pdo->exec("INSERT INTO chat (id, type) VALUES (-1, 'group'), (3, 'private'), (4, 'channel')");
        $first = $this->create('<b>Вітаємо!</b>');
        self::assertSame('success', $first['type']);
        $this->pdo->exec("INSERT INTO chat (id, type) VALUES (2, 'private')");
        $second = $this->create('Друге');
        [$new, $old] = $this->all();
        self::assertSame($second['id'], $new['id']);
        self::assertSame(2, $new['total']);
        self::assertSame($first['id'], $old['id']);
        self::assertSame(1, $old['total']);
        self::assertSame('queued', $old['status']);
        self::assertIsInt($old['created_at']);
        self::assertNull($old['started_at']);
        self::assertNull($old['finished_at']);
        self::assertSame([], $this->telegram->requests);
        self::assertSame(['type' => 'success'], $this->cancel($new['id']));
        $this->cancel($new['id'], 409);
        $this->cancel(999, 409);
        self::assertTrue((new MailingTask())->run());
        self::assertFalse((new MailingTask())->run());
        self::assertCount(1, $this->telegram->requests);
        $request = $this->telegram->requests[0];
        self::assertSame('sendMessage', $request['method']);
        self::assertSame('1', $request['params']['chat_id']);
        self::assertSame('HTML', $request['params']['parse_mode']);
        self::assertSame('<b>Вітаємо!</b>', $request['params']['text']);
        [$new, $old] = $this->all();
        self::assertSame('cancelled', $new['status']);
        self::assertSame('done', $old['status']);
        self::assertSame(1, $old['sent']);
        self::assertIsInt($old['started_at']);
        self::assertIsInt($old['finished_at']);
        $this->cancel($old['id'], 409);
    }

    public function testBatchRateAndRestartWithCompetingWorker(): void
    {
        $this->chats(22);
        Mailings::create('Привіт!');
        $other = new PDO('mysql:host=' . $_ENV['DB_HOST'] . ';port=' . $_ENV['DB_PORT'] . ';dbname=' . $_ENV['DB_DATABASE'],
            $_ENV['DB_USERNAME'], $_ENV['DB_PASSWORD']);
        self::assertSame(1, $other->query("SELECT GET_LOCK(CONCAT('mailing:', DATABASE()), 0)")->fetchColumn());
        self::assertFalse((new MailingTask())->run());
        self::assertSame([], $this->telegram->requests);
        unset($other);

        $times = [];
        $this->telegram->client->getConfig('handler')->push(Middleware::tap(function () use (&$times) {
            $times[] = hrtime(true);
        }));
        self::assertTrue((new MailingTask())->run());
        $progress = $this->all()[0];
        self::assertSame('running', $progress['status']);
        self::assertSame(count($times), $progress['sent']);
        self::assertLessThanOrEqual(20, $progress['sent']);
        while (count($times) < 22) {
            self::assertTrue((new MailingTask())->run());
        }
        self::assertFalse((new MailingTask())->run());
        self::assertGreaterThanOrEqual(1_000_000_000, $times[20] - $times[0]);
        self::assertSame(array_map('strval', range(1, 22)), array_column(array_column($this->telegram->requests, 'params'), 'chat_id'));
        self::assertSame('done', $this->all()[0]['status']);
    }

    public function testCancelDuringFirstSend(): void
    {
        $this->chats(3);
        $id = Mailings::create('Новини');
        $this->telegram->client->getConfig('handler')->push(Middleware::tap(function () use ($id) {
            self::assertFalse($this->pdo->inTransaction());
            Mailings::cancel($id);
        }));
        self::assertTrue((new MailingTask())->run());
        self::assertFalse((new MailingTask())->run());
        self::assertCount(1, $this->telegram->requests);
        $row = $this->all()[0];
        self::assertSame('cancelled', $row['status']);
        self::assertSame(1, $row['sent']);
        self::assertNull($row['error']);
    }

    public function testBusyChatYieldsWithoutSpendingAnAttempt(): void
    {
        $this->chats(1);
        Mailings::create('Новини');
        $this->pdo->exec("INSERT INTO request_limiter (method, chat_id, created_at)
            VALUES ('sendInvoice', 1, NOW() + INTERVAL 1 MINUTE)");
        self::assertFalse((new MailingTask())->run());
        self::assertSame([], $this->telegram->requests);
        self::assertSame(0, $this->pdo->query('SELECT attempts FROM mailing_recipients')->fetchColumn());
        $this->advanceToRetry();
        self::assertTrue((new MailingTask())->run());
        self::assertSame(1, $this->all()[0]['sent']);
    }

    public function testBlockedAndMissingChatsDoNotStopSending(): void
    {
        $this->chats(3);
        Mailings::create('Новини');
        $this->telegram->queueError(403, 'Forbidden');
        $this->telegram->queueError(400, 'Bad Request: chat not found');
        self::assertTrue((new MailingTask())->run());
        $row = $this->all()[0];
        self::assertSame('done', $row['status']);
        self::assertSame(1, $row['blocked']);
        self::assertSame(1, $row['failed']);
        self::assertSame(1, $row['sent']);
    }

    public function testInvalidHtmlStopsAtFirstRecipient(): void
    {
        $this->chats(3);
        Mailings::create('<b>Новини');
        $this->telegram->queueError(400, "Bad Request: can't parse entities: SECRET");
        self::assertTrue((new MailingTask())->run());
        self::assertFalse((new MailingTask())->run());
        self::assertCount(1, $this->telegram->requests);
        $row = $this->all()[0];
        self::assertSame('cancelled', $row['status']);
        self::assertSame(1, $row['failed']);
        self::assertStringContainsString('HTML', $row['error']);
        self::assertStringNotContainsString('SECRET', $row['error']);
        self::assertIsInt($row['finished_at']);
    }

    public function testInvalidBotTokenStopsSending(): void
    {
        $this->chats(2);
        Mailings::create('Новини');
        $this->telegram->queueError(401, 'Unauthorized');
        self::assertTrue((new MailingTask())->run());
        self::assertCount(1, $this->telegram->requests);
        self::assertStringContainsString('токен', $this->all()[0]['error']);
    }

    private function advanceToRetry(): void
    {
        $this->pdo->exec("UPDATE mailing_recipients SET next_attempt_at = NOW() WHERE next_attempt_at IS NOT NULL");
        $this->pdo->exec("UPDATE request_limiter SET created_at = NOW() - INTERVAL 1 MINUTE");
    }

    public function testRetryAfterSurvivesRestartAndPausesAllRecipients(): void
    {
        $this->chats(2);
        Mailings::create('Новини');
        $this->telegram->queueError(429, 'Too Many Requests', ['retry_after' => 90]);
        $before = $this->pdo->query('SELECT UNIX_TIMESTAMP()')->fetchColumn();
        self::assertTrue((new MailingTask())->run());
        $retry = $this->pdo->query('SELECT UNIX_TIMESTAMP(next_attempt_at), attempts FROM mailing_recipients WHERE user_id = 1')
            ->fetch(PDO::FETCH_NUM);
        self::assertGreaterThanOrEqual($before + 90, $retry[0]);
        self::assertSame(0, $retry[1]);
        self::assertFalse((new MailingTask())->run());
        self::assertCount(1, $this->telegram->requests);
        $this->advanceToRetry();
        self::assertTrue((new MailingTask())->run());
        self::assertSame(2, $this->all()[0]['sent']);
        self::assertCount(3, $this->telegram->requests);
    }

    public function testNetworkErrorsAreRetriedThreeTimesAndOtherRecipientsProceed(): void
    {
        $this->chats(2);
        Mailings::create('Новини');
        $this->telegram->queueTimeout();
        $this->telegram->queueError(503, 'Service unavailable');
        self::assertTrue((new MailingTask())->run());
        self::assertFalse((new MailingTask())->run());
        self::assertSame(0, $this->all()[0]['failed']);
        for ($retry = 1; $retry <= 3; $retry++) {
            $this->advanceToRetry();
            $this->telegram->queueTimeout();
            self::assertTrue((new MailingTask())->run());
            self::assertFalse((new MailingTask())->run());
        }
        self::assertSame(['1', '2', '1', '2', '1', '1'], array_column(array_column($this->telegram->requests, 'params'), 'chat_id'));
        $row = $this->all()[0];
        self::assertSame('done', $row['status']);
        self::assertSame(1, $row['sent']);
        self::assertSame(1, $row['failed']);
    }
}
