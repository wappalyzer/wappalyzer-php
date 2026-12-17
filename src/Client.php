<?php
declare(strict_types=1);

namespace Wappalyzer;

final class ApiException extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly array $data, public readonly array $headers)
    {
        parent::__construct("Wappalyzer returned HTTP $status", $status);
    }
}

final class Client
{
    public function __construct(private ?string $key = null, private string $baseUrl = 'https://api.wappalyzer.com/v3')
    {
        $url = parse_url($baseUrl);
        if (empty($url['host']) || !(($url['scheme'] ?? '') === 'https' ||
            (($url['scheme'] ?? '') === 'http' && $url['host'] === '127.0.0.1'))) {
            throw new \InvalidArgumentException('Use an HTTPS API endpoint');
        }
    }

    private static function segment(string $value): string
    {
        if (in_array($value, ['', '.', '..'], true)) {
            throw new \InvalidArgumentException('Invalid path parameter');
        }
        return rawurlencode($value);
    }

    private function request(string $method, string $path, array $params, array $options): array
    {
        $headers = ['Accept: application/json'];
        $values = ['Authorization' => $this->key ? 'Bearer ' . $this->key : null,
            'Idempotency-Key' => $options['idempotencyKey'] ?? null,
            'Wappalyzer-Quote-Id' => $options['quoteId'] ?? null,
            'Payment-Signature' => $options['paymentSignature'] ?? null,
            'Wappalyzer-Payment-Token' => $options['paymentToken'] ?? null];
        foreach ($values as $name => $value) {
            if ($value === null) continue;
            if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new \InvalidArgumentException("Invalid $name");
            }
            $headers[] = "$name: $value";
        }
        $url = rtrim($this->baseUrl, '/') . $path;
        if ($method === 'GET' && $params) $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $curl = curl_init($url);
        $responseHeaders = [];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode((object)$params, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$responseHeaders) {
                if (str_contains($line, ':')) {
                    [$key, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower($key)] = trim($value);
                }
                return strlen($line);
            },
        ]);
        $raw = curl_exec($curl);
        if ($raw === false) throw new \RuntimeException(curl_error($curl));
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status >= 300) {
            $error = json_decode($raw, true);
            throw new ApiException($status, is_array($error) ? $error : [], $responseHeaders);
        }
        return ['status' => $status, 'headers' => $responseHeaders, 'data' => json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
    }

    /** Retrieve the machine-readable OpenAPI 3.1 specification */
    public function getOpenApiSpec(array $options = []): array
    {
        return $this->request('GET', '/openapi.json', [], $options);
    }

    /** List or search detected technologies in the public catalog */
    public function listTechnologies(array $query = [], array $options = []): array
    {
        return $this->request('GET', '/technologies', $query, $options);
    }

    /** List technology categories in the public catalog */
    public function listCategories(array $options = []): array
    {
        return $this->request('GET', '/categories', [], $options);
    }

    /** Price any billable v3 operation before spending credits or cash */
    public function createQuote(array $body, array $options = []): array
    {
        return $this->request('POST', '/quotes', $body, $options);
    }

    /** Search companies by name or brand to discover candidate websites */
    public function searchCompanies(array $body, array $options = []): array
    {
        return $this->request('POST', '/companies/search', $body, $options);
    }

    /** Resolve one company name to its best-matching primary hostname */
    public function resolveCompany(array $body, array $options = []): array
    {
        return $this->request('POST', '/companies/resolve', $body, $options);
    }

    /** Look up technologies and enrichment for one or more websites (stored or live) */
    public function createLookup(array $body, array $options = []): array
    {
        return $this->request('POST', '/lookups', $body, $options);
    }

    /** Retrieve dated technology change history and detection evidence for a website */
    public function getWebsiteHistory(string $host, array $query = [], array $options = []): array
    {
        return $this->request('GET', '/websites/' . self::segment($host) . '/history', $query, $options);
    }

    /** List observed website-serving subdomains for a domain */
    public function listDomainSubdomains(string $domain, array $query = [], array $options = []): array
    {
        return $this->request('GET', '/domains/' . self::segment($domain) . '/subdomains', $query, $options);
    }

    /** Verify one or more email addresses via SMTP checks */
    public function verifyEmails(array $body, array $options = []): array
    {
        return $this->request('POST', '/verify', $body, $options);
    }

    /** Count a v5 audience (0 credits) or pull metered rows (1 credit/row, min 10) */
    public function queryAudience(array $body, array $options = []): array
    {
        return $this->request('POST', '/audiences/query', $body, $options);
    }

    /** Compute a single-dimension distribution breakdown for a v5 audience (1 credit) */
    public function breakdownAudience(array $body, array $options = []): array
    {
        return $this->request('POST', '/audiences/breakdown', $body, $options);
    }

    /** Start an asynchronous snapshot-pinned audience export (1 credit/row, min 10) */
    public function createExport(array $body, array $options = []): array
    {
        return $this->request('POST', '/exports', $body, $options);
    }

    /** Poll status and fetch results for an asynchronous v3 job */
    public function getJob(string $id, array $options = []): array
    {
        return $this->request('GET', '/jobs/' . self::segment($id), [], $options);
    }

    /** Read Watchlist changes and completed lead list export events */
    public function listWorkflowEvents(array $query = [], array $options = []): array
    {
        return $this->request('GET', '/events', $query, $options);
    }

    /** Read remaining API credits, wallet credits, effective access rail, and per-key monthly cap */
    public function getCreditBalance(array $options = []): array
    {
        return $this->request('GET', '/credits/balance', [], $options);
    }

    /** Poll an accountless `402` order using its `ordtok_...` capability token */
    public function getOrder(string $id, array $options = []): array
    {
        return $this->request('GET', '/orders/' . self::segment($id), [], $options);
    }
}
