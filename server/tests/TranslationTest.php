<?php

namespace Tests;

use AdminPanel\Service\BotText;
use PHPUnit\Framework\TestCase;

final class TranslationTest extends TestCase
{
    public function testCatalogsHaveTheSameKeysAndNamedPlaceholders(): void
    {
        $expected = null;
        foreach (['uk', 'en', 'ru'] as $language) {
            $texts = require dirname(__DIR__) . "/lang/$language.php";
            $signature = [];
            foreach ($texts as $key => $text) {
                self::assertIsString($text);
                self::assertNotSame('', trim($text));
                preg_match_all('/\{[a-z_]+\}/', $text, $matches);
                sort($matches[0]);
                $signature[$key] = $matches[0];
            }
            ksort($signature);
            $expected ??= $signature;
            self::assertSame($expected, $signature, $language);
        }
    }

    public function testEveryTranslationKeyUsedByBotExists(): void
    {
        $root = dirname(__DIR__);
        $texts = require $root . '/lang/uk.php';
        $keys = array_values(BotText::MENU);
        foreach (['pending', 'paid', 'delivered', 'expired', 'refunded', 'refund_failed'] as $status) {
            $keys[] = 'status.' . $status;
        }
        foreach (array_merge(glob($root . '/BotCommands/*.php'), glob($root . '/AdminPanel/service/*.php')) as $file) {
            preg_match_all("/(?:->get|new OrderError)\(\s*'([a-z_.]+)'/", file_get_contents($file), $matches);
            foreach ($matches[1] as $key) {
                if ($key !== 'status.') $keys[] = $key;
            }
        }
        self::assertSame([], array_diff(array_unique($keys), array_keys($texts)));
        self::assertSame([], array_diff(array_keys($texts), $keys));
    }
}
