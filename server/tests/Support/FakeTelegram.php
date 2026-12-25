<?php

namespace Tests\Support;

use AdminPanel\Service\BotFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\RejectedPromise;
use GuzzleHttp\Psr7\Response;
use Longman\TelegramBot\Request;
use Psr\Http\Message\RequestInterface;

final class FakeTelegram
{
    public array $requests = [];
    public array $filenames = [];
    public readonly Client $client;
    private array $responses = [];

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => 'https://telegram.invalid',
            'handler' => HandlerStack::create($this->respond(...)),
        ]);
        BotFactory::setClient($this->client);
    }

    public function queue(array $response): void
    {
        $this->responses[] = $response;
    }

    public function queueError(int $code, string $description, array $parameters = []): void
    {
        $this->queue(['ok' => false, 'error_code' => $code, 'description' => $description, 'parameters' => $parameters]);
    }

    public function queueTimeout(): void
    {
        $this->responses[] = null;
    }

    public function feed(array $update): bool
    {
        $bot = BotFactory::create();
        Request::setLimiter(false);
        $bot->setCustomInput(json_encode($update, JSON_THROW_ON_ERROR));
        return $bot->handle();
    }

    private function respond(RequestInterface $request): PromiseInterface
    {
        $method = basename($request->getUri()->getPath());
        $body = (string) $request->getBody();
        $type = $request->getHeaderLine('Content-Type');
        if (str_starts_with($type, 'application/json')) {
            $params = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } elseif (preg_match('/multipart\/form-data; boundary=(.+)/', $type, $match)) {
            if (preg_match('/filename="([^"]+)"/', $body, $filename)) {
                $this->filenames[count($this->requests)] = $filename[1];
            }
            $params = [];
            foreach (explode('--' . $match[1], $body) as $part) {
                if (preg_match('/name="([^"]+)".*?\r\n\r\n(.*)\r\n$/s', $part, $fields)) {
                    $params[$fields[1]] = $fields[2];
                }
            }
        } else {
            parse_str($body, $params);
        }

        $this->requests[] = ['method' => $method, 'params' => $params];
        if ($this->responses) {
            $result = array_shift($this->responses);
            if ($result === null) {
                return new RejectedPromise(new ConnectException('Operation timed out', $request, null, ['errno' => 28]));
            }
        } else {
            $result = ['ok' => true, 'result' => true];
            if ($method === 'copyMessage') {
                $result['result'] = ['message_id' => count($this->requests)];
            }
            if (isset($params['chat_id']) && (str_starts_with($method, 'send') || str_starts_with($method, 'editMessage'))) {
                $result['result'] = [
                    'message_id' => (int) ($params['message_id'] ?? count($this->requests)),
                    'date' => time(),
                    'chat' => ['id' => (int) $params['chat_id'], 'type' => 'private'],
                    'text' => $params['text'] ?? '',
                ];
            }
        }
        return new FulfilledPromise(new Response($result['error_code'] ?? 200, [], json_encode($result, JSON_THROW_ON_ERROR)));
    }
}
