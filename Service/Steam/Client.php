<?php

namespace VersoBit\XFSteam\Service\Steam;

use XF\Service\AbstractService;

class Client extends AbstractService
{
	public const ADDON_ID = 'VersoBit/XFSteam';
	public const DEFAULT_CACHE_TTL = 86400;

	protected $webApiBaseUrl = 'https://api.steampowered.com';
	protected $storeServiceEndpoint = 'https://partner.steam-api.com/IStoreService';
	protected $storeAppDetailsEndpoint = 'https://store.steampowered.com/api/appdetails';

	/**
	 * Returns the optional Steam Web API key configured in src/config.php.
	 */
	public function getApiKey(): string
	{
		$config = $this->app->config();
		$xfSteam = $config['xfSteam'] ?? [];

		return isset($xfSteam['apiKey']) ? trim((string)$xfSteam['apiKey'], " \n\r\t\v\0") : '';
	}

	public function hasApiKey(): bool
	{
		return $this->getApiKey() !== '';
	}

	/**
	 * Extracts a Steam Store app id from app URLs such as:
	 * https://store.steampowered.com/app/434063/OMSI_2_AddOn_London/
	 */
	public function extractAppIdFromUrl(string $url): ?int
	{
		$url = trim($url, " \n\r\t\v\0");
		if ($url === '')
		{
			return null;
		}

		$parts = @parse_url($url);
		if (!$parts || empty($parts['path']))
		{
			return null;
		}

		$host = strtolower((string)($parts['host'] ?? ''));
		if ($host && !preg_match('#(^|\.)store\.steampowered\.com$#', $host))
		{
			return null;
		}

		if (!preg_match('#(?:^|/)app/([1-9][0-9]*)(?:/|$)#i', $parts['path'], $match))
		{
			return null;
		}

		$appId = (int)$match[1];

		return $appId > 0 ? $appId : null;
	}

	/**
	 * Resolves a Steam Store app URL into a normalized app payload with appid and name.
	 */
	public function resolveStoreAppUrl(string $url, bool $useCache = true): ?array
	{
		$appId = $this->extractAppIdFromUrl($url);
		if (!$appId)
		{
			return null;
		}

		$details = $this->getStoreAppDetails($appId, $useCache);
		if (!$details)
		{
			return [
				'appid' => $appId,
				'name' => ''
			];
		}

		return [
			'appid' => $appId,
			'name' => (string)($details['name'] ?? ''),
			'details' => $details
		];
	}

	public function getStoreAppName(int $appId, bool $useCache = true): string
	{
		$details = $this->getStoreAppDetails($appId, $useCache);

		return $details ? (string)($details['name'] ?? '') : '';
	}

	/**
	 * Fetches Steam Store app details. The Store endpoint does not require a key.
	 */
	public function getStoreAppDetails(int $appId, bool $useCache = true): ?array
	{
		if ($appId <= 0)
		{
			return null;
		}

		$cacheKey = 'store_app_' . $appId;
		if ($useCache)
		{
			$cached = $this->getCachedValue($cacheKey);
			if (is_array($cached))
			{
				return $cached;
			}
		}

		try
		{
			$response = $this->requestJson($this->storeAppDetailsEndpoint, [
				'appids' => $appId,
				'filters' => 'basic'
			]);
		}
		catch (\Throwable $e)
		{
			$this->app->logException($e, false, '[VersoBit] XF Steam: ');

			return null;
		}

		$payload = $response[(string)$appId] ?? null;
		if (!is_array($payload) || empty($payload['success']) || !is_array($payload['data'] ?? null))
		{
			return null;
		}

		$data = $payload['data'];
		$data['appid'] = (int)($data['steam_appid'] ?? $appId);

		$this->setCachedValue($cacheKey, $data, self::DEFAULT_CACHE_TTL);

		return $data;
	}

	public function clearCache(): void
	{
		$this->app->simpleCache()->deleteSet(self::ADDON_ID);
	}

	/**
	 * Calls a Steam Web API method. When an API key is configured, it is sent
	 * automatically unless $withApiKey is false.
	 */
	public function requestWebApi(
		string $interface,
		string $method,
		string $version = 'v1',
		array $params = [],
		bool $withApiKey = true
	): array
	{
		$interface = trim($interface, '/');
		$method = trim($method, '/');
		$version = trim($version, '/');

		if ($interface === '' || $method === '' || $version === '')
		{
			throw new \InvalidArgumentException('Steam Web API interface, method, and version are required.');
		}

		if ($withApiKey && !isset($params['key']))
		{
			$key = $this->getApiKey();
			if ($key !== '')
			{
				$params['key'] = $key;
			}
		}

		if (!isset($params['format']))
		{
			$params['format'] = 'json';
		}

		$url = rtrim($this->webApiBaseUrl, '/') . '/'
			. rawurlencode($interface) . '/'
			. rawurlencode($method) . '/'
			. rawurlencode($version) . '/';

		return $this->requestJson($url, $params);
	}

	/**
	 * Calls a keyed Steam Store service method using input_json.
	 */
	public function requestStoreService(string $method, array $input = [], string $version = 'v1'): array
	{
		$key = $this->getApiKey();
		if ($key === '')
		{
			throw new \RuntimeException('Steam API key is not configured.');
		}

		$method = trim($method, '/');
		$version = trim($version, '/');
		if ($method === '' || $version === '')
		{
			throw new \InvalidArgumentException('Steam Store service method and version are required.');
		}

		return $this->requestJson(
			rtrim($this->storeServiceEndpoint, '/') . '/' . rawurlencode($method) . '/' . rawurlencode($version) . '/',
			[
				'key' => $key,
				'input_json' => json_encode($input, JSON_UNESCAPED_SLASHES)
			]
		);
	}

	protected function requestJson(string $url, array $query = []): array
	{
		$options = [
			'exceptions' => false,
			'timeout' => 10,
			'headers' => [
				'Accept' => 'application/json'
			]
		];

		if ($query)
		{
			$options['query'] = $query;
		}

		$response = $this->app->http()->client()->get($url, $options);
		$statusCode = $response->getStatusCode();
		if ($statusCode < 200 || $statusCode >= 300)
		{
			throw new \RuntimeException("Steam API request failed with HTTP status {$statusCode}.");
		}

		$body = $response->getBody()->getContents();
		$data = json_decode($body, true);
		if (!is_array($data))
		{
			throw new \RuntimeException('Steam API returned an invalid JSON response.');
		}

		return $data;
	}

	protected function getCachedValue(string $key)
	{
		$entry = $this->app->simpleCache()->getValue(self::ADDON_ID, $key);
		if (!is_array($entry))
		{
			return null;
		}

		if (!empty($entry['expires']) && $entry['expires'] < \XF::$time)
		{
			return null;
		}

		return $entry['value'] ?? null;
	}

	protected function setCachedValue(string $key, $value, int $ttl): void
	{
		$this->app->simpleCache()->setValue(self::ADDON_ID, $key, [
			'expires' => \XF::$time + $ttl,
			'value' => $value
		]);
	}
}
