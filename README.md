# [VersoBit] Steam

Reusable XenForo 2 add-on exposing a shared Steam API client for other add-ons.

## Installation

Copy this add-on to:

```text
src/addons/VersoBit/XFSteam
```

Then install it from the XenForo Admin control panel or CLI.

## Configuration

Steam Store app lookups do not require an API key, but the service reads a Steam Web API key from XenForo config for keyed Steam Web API use.

Add this to `src/config.php` when a key is needed:

```php
$config['xfSteam'] = [
    'apiKey' => 'your-steam-web-api-key'
];
```

Do not commit production keys to the repository.

## Public service API

Other add-ons can create the service through XenForo's service locator:

```php
/** @var \VersoBit\XFSteam\Service\Steam\Client $steam */
$steam = \XF::app()->service('VersoBit\\XFSteam:Steam\\Client');

$resolved = $steam->resolveStoreAppUrl('https://store.steampowered.com/app/434063/OMSI_2_AddOn_London/');
// [
//     'appid' => 434063,
//     'name' => 'OMSI 2 Add-on London',
//     'details' => [...]
// ]

$appId = $steam->extractAppIdFromUrl($url);
$details = $steam->getStoreAppDetails($appId);
$name = $steam->getStoreAppName($appId);

$appListPage = $steam->requestStoreService('GetAppList', [
    'include_games' => true,
    'include_dlc' => true,
    'max_results' => 1000
]);

$generic = $steam->requestWebApi('ISteamApps', 'GetAppList', 'v2', [], false);
```

### Methods

- `getApiKey(): string`
- `hasApiKey(): bool`
- `extractAppIdFromUrl(string $url): ?int`
- `resolveStoreAppUrl(string $url, bool $useCache = true): ?array`
- `getStoreAppDetails(int $appId, bool $useCache = true): ?array`
- `getStoreAppName(int $appId, bool $useCache = true): string`
- `requestWebApi(string $interface, string $method, string $version = 'v1', array $params = [], bool $withApiKey = true): array`
- `requestStoreService(string $method, array $input = [], string $version = 'v1'): array`
- `clearCache(): void`

Store app details are cached in XenForo simple cache under the add-on id `VersoBit/XFSteam`.
