<?php

namespace AdminPanel\Service;

use AdminPanel\Module\DB;
use Longman\TelegramBot\DB as TelegramDB;
use Longman\TelegramBot\Exception\InvalidBotTokenException;
use Longman\TelegramBot\Exception\TelegramException;
use Longman\TelegramBot\Request;
use PDO;
use Throwable;

final class MailingTask implements WorkerTask
{
    private const BATCH_SIZE = 20;
    private const MAX_RETRIES = 3;

    public function run(): bool
    {
        // A session lock shares the send budget across workers without locking out cancellation.
        $db = DB::getPdo();
        if (!$db->query("SELECT GET_LOCK(CONCAT('mailing:', DATABASE()), 0)")->fetchColumn()) {
            return false;
        }
        try {
            return $this->batch($db);
        } finally {
            $db->query("SELECT RELEASE_LOCK(CONCAT('mailing:', DATABASE()))");
        }
    }

    private function batch(PDO $db): bool
    {
        $mailing = $db->query("SELECT id, text FROM mailings m
            WHERE status IN ('queued', 'running') AND EXISTS (
                SELECT 1 FROM mailing_recipients WHERE mailing_id = m.id AND status = 'pending'
                    AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
            ) ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$mailing) return false;

        // Telegram's cooldown applies even if the affected mailing has since been cancelled.
        if ($db->query("SELECT 1 FROM mailing_recipients
            WHERE next_attempt_at > NOW() AND error = 'retry_after' LIMIT 1")->fetchColumn()) {
            return false;
        }

        $id = $mailing['id'];
        $db->prepare("UPDATE mailings SET status = 'running', started_at = NOW()
            WHERE id = ? AND status = 'queued'")->execute([$id]);
        $next = $db->prepare("SELECT r.user_id, r.attempts, u.first_name FROM mailing_recipients r
            JOIN mailings m ON m.id = r.mailing_id
            LEFT JOIN user u ON u.id = r.user_id
            WHERE m.id = ? AND m.status = 'running' AND r.status = 'pending'
                AND (r.next_attempt_at IS NULL OR r.next_attempt_at <= NOW())
            ORDER BY r.next_attempt_at, r.user_id LIMIT 1");

        BotFactory::create();
        $deadline = hrtime(true) + 1_200_000_000;
        $count = 0;
        while ($count < self::BATCH_SIZE && hrtime(true) < $deadline) {
            $next->execute([$id]);
            $recipient = $next->fetch(PDO::FETCH_ASSOC);
            if (!$recipient) break;

            // Longman's blocking limiter can wait for a minute. Yield to order processing instead.
            $limits = TelegramDB::getTelegramRequestCount($recipient['user_id']);
            if ($limits['LIMIT_PER_SEC'] || $limits['LIMIT_PER_SEC_ALL'] >= 30) break;
            TelegramDB::insertTelegramRequest('sendMessage', ['chat_id' => $recipient['user_id']]);
            $continue = $this->send($id, $recipient, Mailings::personalize($mailing['text'], $recipient));
            $count++;
            // Include the last slot before handing the lock to the next worker.
            usleep(50_000);
            if (!$continue) break;
        }
        return $count > 0;
    }

    private function send(int $id, array $recipient, string $text): bool
    {
        $user = $recipient['user_id'];
        Request::setLimiter(false);
        try {
            $response = Request::sendMessage(['chat_id' => $user, 'text' => $text, 'parse_mode' => 'HTML']);
        } catch (InvalidBotTokenException) {
            return $this->record($id, $user, 'failed', 'Перевірте токен бота в налаштуваннях.');
        } catch (TelegramException) {
            // Longman turns a transport timeout into an invalid response.
            $response = null;
        } finally {
            Request::setLimiter(true);
        }

        if ($response?->isOk()) {
            return $this->record($id, $user, 'sent');
        }
        $code = (int) $response?->getErrorCode();
        $retry = $response?->getParameters()['retry_after'] ?? null;
        if ($code === 429 || $retry !== null) {
            $this->record($id, $user, 'pending', 'retry_after', max(1, (int) ($retry ?? 1)));
            return false;
        }
        if ($code === 403) {
            return $this->record($id, $user, 'blocked');
        }
        if ($code === 400 && preg_match('/parse entities|entity|html|start tag|end tag|message (?:text is empty|is too long)/i', (string) $response->getDescription())) {
            return $this->record($id, $user, 'failed', 'Telegram відхилив повідомлення. Перевірте текст і HTML-розмітку.');
        }
        if (($code === 0 || $code >= 500) && $recipient['attempts'] < self::MAX_RETRIES) {
            return $this->record($id, $user, 'pending', null, 5 * (2 ** $recipient['attempts']));
        }
        return $this->record($id, $user, 'failed');
    }

    private function record(int $id, int $user, string $status, ?string $error = null, ?int $delay = null): bool
    {
        $db = DB::getPdo();
        $stop = $status === 'failed' && $error !== null;
        $db->beginTransaction();
        try {
            // DATETIME stores whole seconds. Round up to avoid retrying too early.
            $db->prepare("UPDATE mailing_recipients SET status = ?, error = ?,
                    attempts = attempts + ?, next_attempt_at = TIMESTAMPADD(SECOND, ?, NOW())
                WHERE mailing_id = ? AND user_id = ?")
                ->execute([$status, $error, $error === 'retry_after' ? 0 : 1, $delay === null ? null : $delay + 1, $id, $user]);

            $finish = $db->prepare("UPDATE mailings SET status = ?, finished_at = NOW()
                WHERE id = ? AND status = 'running' AND (? OR NOT EXISTS (
                    SELECT 1 FROM mailing_recipients WHERE mailing_id = ? AND status = 'pending'
                ))");
            $finish->execute([$stop ? 'cancelled' : 'done', $id, (int) $stop, $id]);
            $db->commit();
            return !$stop && !$finish->rowCount();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
