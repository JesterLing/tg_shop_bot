<?php

namespace AdminPanel\Endpoints;

use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Cookie\SetCookie;
use GuzzleHttp\Psr7\Utils;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;

use AdminPanel\Model\Admins;
use AdminPanel\Model\Settings;

use AdminPanel\Middleware\ApiError;
use AdminPanel\Model\Files;

final class AuthController
{
	public function auth(ServerRequest $request, Response $response): Response
	{
		$params = json_decode($request->getBody()->getContents(), true);
		$secret = $params['secret'] ?? null;
		if (!is_string($secret) || $secret === '') throw new ApiError('Не вказано код входу.');

		$admins = Admins::getBySecret($secret);
		$refresh_token = bin2hex(random_bytes(32));
		if (!$admins || !Admins::consumeSecret($admins['id'], $secret, $refresh_token)) {
			throw new ApiError('Посилання недійсне або термін його дії минув.', 401);
		}
		$jwt = $this->generateToken($admins['id']);
		$conf = Settings::getOnly(['type']);
		$body = Utils::streamFor(json_encode([
			'type' => 'success',
			'refresh_token' => $refresh_token,
			'user' => [
				'user_id' => $admins['user_id'],
				'username' => $admins['username'],
				'first_name' => $admins['first_name'],
				'last_name' => $admins['last_name'],
				'photo' => Files::publicImage($admins['path'])
			],
			'configs' => $conf
		]));
		return $response->withHeader('Set-Cookie', (string)$jwt)->withBody($body);
	}

	public function refresh(ServerRequest $request, Response $response): Response
	{
		$params = json_decode($request->getBody()->getContents(), true);
		$cookie = $request->getCookieParams()['jwt'] ?? null;
		$refresh = $params['refresh'] ?? null;
		$invalid = new ApiError('Не вдалося оновити сеанс. Увійдіть знову.', 401);
		if (!is_string($cookie) || !is_string($refresh) || $refresh === '') throw $invalid;
		try {
			JWT::decode($cookie, new Key($_ENV['KEY'], 'HS256'));
		} catch (ExpiredException $e) {
			$id = $e->getPayload()->aud ?? null;
			$next = bin2hex(random_bytes(32));
			if (!is_int($id) || !Admins::rotateRefresh($id, $refresh, $next)) throw $invalid;
			return $response->withHeader('Set-Cookie', (string) $this->generateToken($id))
				->withBody(Utils::streamFor(json_encode(['type' => 'success', 'refresh_token' => $next])));
		} catch (\DomainException | \UnexpectedValueException $e) {
			throw $invalid;
		}
		throw new ApiError('Токен ще активний.');
	}

	private function generateToken(int $aud): SetCookie
	{
		$time = new \DateTimeImmutable();
		$payload = [
			'aud' => $aud,
			'iss' => $_ENV['APP_URL'],
			'iat' => $time->getTimestamp(),
			'exp' => $time->modify('+10 minutes')->getTimestamp()
		];
		$jwt = JWT::encode($payload, $_ENV['KEY'], 'HS256');
		$cookie = new SetCookie([
			'Name' => 'jwt',
			'Value' => $jwt,
			'Expires' => $time->modify('+1 year')->getTimestamp(),
			'HttpOnly' => true,
			'Path' => '/',
			'Secure' => strtolower((string) parse_url($_ENV['APP_URL'], PHP_URL_SCHEME)) === 'https',
			'SameSite' => 'Strict'
		]);
		return $cookie;
	}
}
