<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class MikrotikService
{
    protected Router $router;

    protected bool $useStandard;

    public function __construct(Router $router, bool $useStandard = false)
    {
        $this->router = $router;
        $this->useStandard = $useStandard;
    }

    /**
     * HTTP Client configuration.
     */
    protected function client(): PendingRequest
    {
        return Http::withBasicAuth(
            $this->router->username,
            $this->router->password
        )
            ->acceptJson()
            ->asJson()
            ->withOptions([
                'verify' => false,
            ])
            ->connectTimeout(5)
            ->timeout(8);
    }

    /**
     * Build RouterOS REST API URL.
     */

    protected function buildUrl(string $uri): string
    {
        $baseUrl = sprintf(
            '%s://%s:%s',
            $this->router->protocol,
            $this->router->address,
            $this->router->port
        );

        $basePath = $this->useStandard
            ? '/rest'
            : '/rest/user-manager';

        $uri = trim($uri, '/');

        return rtrim($baseUrl, '/')
            . $basePath
            . ($uri !== '' ? '/' . $uri : '');
    }

    /**
     * Send HTTP request.
     */
    protected function request(
        string $method,
        string $uri,
        array $data = []
    ): Response {
        $url = $this->buildUrl($uri);

        $response = match (strtoupper($method)) {
            'GET' => $this->client()->get($url, $data),
            'POST' => $this->client()->post($url, $data),
            'PUT' => $this->client()->put($url, $data),
            'PATCH' => $this->client()->patch($url, $data),
            'DELETE' => $this->client()->delete($url, $data),
            default => throw new InvalidArgumentException(
                "HTTP method {$method} tidak didukung."
            ),
        };

        return $response->throw();
    }

    /**
     * GET request.
     */
    public function get(string $uri, array $query = []): array
    {
        return $this->request('GET', $uri, $query)->json() ?? [];
    }

    /**
     * POST request.
     */
    public function post(string $uri, array $data = []): array
    {
        return $this->request('POST', $uri, $data)->json() ?? [];
    }

    /**
     * PUT request.
     */
    public function put(string $uri, array $data = []): array
    {
        return $this->request('PUT', $uri, $data)->json() ?? [];
    }

    /**
     * PATCH request.
     */
    public function patch(string $uri, array $data = []): array
    {
        return $this->request('PATCH', $uri, $data)->json() ?? [];
    }

    /**
     * DELETE request.
     */
    public function delete(string $uri): bool
    {
        return $this->request('DELETE', $uri)->successful();
    }

    /**
     * Get connected router.
     */
    public function getRouter(): Router
    {
        return $this->router;
    }
}
