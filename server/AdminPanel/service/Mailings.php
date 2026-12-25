<?php

namespace AdminPanel\Service;

use AdminPanel\Module\DB;
use DomainException;
use PDO;
use Throwable;

final class Mailings
{
    private const NAME_LENGTH = 64;

    public static function personalize(string $text, array $recipient): string
    {
        return strtr($text, [
            '{NAME}' => htmlspecialchars(mb_substr((string) $recipient['first_name'], 0, self::NAME_LENGTH)),
            '{USER_TELEGRAM_ID}' => (string) $recipient['user_id'],
        ]);
    }

    public static function create(mixed $message): int
    {
        // One long name must not make Telegram reject the text and stop the whole mailing.
        $longest = ['user_id' => str_repeat('0', 20), 'first_name' => str_repeat('0', self::NAME_LENGTH)];
        if (!is_string($message) || trim($message) === ''
            || mb_strlen(self::personalize($message, $longest), 'UTF-8') > 4096) {
            throw new DomainException('Повідомлення разом із підставленими іменами має містити від 1 до 4096 символів.', 422);
        }

        $db = DB::getPdo();
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO mailings (text) VALUES (?)')->execute([$message]);
            $id = (int) $db->lastInsertId();
            $recipients = $db->prepare("INSERT INTO mailing_recipients (mailing_id, user_id)
                SELECT ?, c.id FROM chat c JOIN user u ON u.id = c.id
                WHERE c.type = 'private' AND u.is_bot = 0");
            $recipients->execute([$id]);
            $total = $recipients->rowCount();
            if (!$total) {
                throw new DomainException('Немає приватних чатів для розсилки.', 422);
            }
            $db->prepare('UPDATE mailings SET total = ? WHERE id = ?')->execute([$total, $id]);
            $db->commit();
            return $id;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function getAll(): array
    {
        return DB::query("SELECT m.id, m.text, m.status, m.total,
                COUNT(IF(r.status = 'sent', 1, NULL)) AS sent,
                COUNT(IF(r.status = 'failed', 1, NULL)) AS failed,
                COUNT(IF(r.status = 'blocked', 1, NULL)) AS blocked,
                UNIX_TIMESTAMP(m.created_at) AS created_at,
                UNIX_TIMESTAMP(m.started_at) AS started_at,
                UNIX_TIMESTAMP(m.finished_at) AS finished_at,
                MAX(IF(m.status = 'cancelled' AND r.status = 'failed', r.error, NULL)) AS error
            FROM mailings m LEFT JOIN mailing_recipients r ON r.mailing_id = m.id
            GROUP BY m.id ORDER BY m.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function cancel(int $id): void
    {
        $stmt = DB::prepare("UPDATE mailings SET status = 'cancelled', finished_at = NOW()
            WHERE id = ? AND status IN ('queued', 'running')");
        $stmt->execute([$id]);
        if (!$stmt->rowCount()) {
            throw new DomainException('Розсилку не знайдено або вже завершено.', 409);
        }
    }
}
