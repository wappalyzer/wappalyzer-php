# Wappalyzer for PHP

Official Wappalyzer API v3 client. Requires PHP 8.1+ with cURL.

```sh
composer require wappalyzer/sdk
```

```php
<?php
require 'vendor/autoload.php';
$client = new Wappalyzer\Client();
$response = $client->createLookup(['targets' => ['store.example']]);
echo $response['data']['items'][0]['technologies'][0]['name'];
```

The sample returns Shopify without a key. For live requests pass a server-side key to the constructor.
Use the final options array for `idempotencyKey` and `quoteId`. Responses contain
`status`, `headers` and `data`. Catch `Wappalyzer\ApiException` for HTTP errors.

Save a unique idempotency key before each billable request and reuse it only for identical retries.
For HTTP 202, wait for the indicated delay and fetch the job by ID.

[API guide and runnable examples](https://www.wappalyzer.com/docs/api/v3/sdks)
