<?php

declare(strict_types=1);

namespace OrigenSalud\CustomerPortal\Services;

use OrigenSalud\CustomerPortal\Config;
use OrigenSalud\Portal\Services\HttpClient;

/**
 * Cliente API para FreeScout (módulo API & Webhooks).
 *
 * Aísla estrictamente las consultas y acciones por el correo del usuario
 * autenticado en Origen Salud y nunca expone notas internas de agentes.
 */
final class FreeScoutService
{
    private bool $enabled;
    private string $baseUrl;
    private string $apiKey;
    private int $mailboxId;

    public function __construct()
    {
        $cfg = Config::freeScout();
        $this->enabled = $cfg['enabled'];
        $this->baseUrl = $cfg['url'];
        $this->apiKey = $cfg['api_key'];
        $this->mailboxId = $cfg['mailbox_id'];
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @return array{ok: bool, items: list<array<string, mixed>>, error: ?string}
     */
    public function listConversationsByEmail(string $email): array
    {
        if (!$this->enabled) {
            return ['ok' => false, 'items' => [], 'error' => 'not_configured'];
        }

        $email = mb_strtolower(trim($email));
        if ($email === '') {
            return ['ok' => false, 'items' => [], 'error' => 'invalid_email'];
        }

        $customerResp = $this->request('GET', '/api/customers', ['email' => $email]);
        if (!$customerResp['ok']) {
            return ['ok' => false, 'items' => [], 'error' => $customerResp['error']];
        }

        $customers = $customerResp['data']['_embedded']['customers']
            ?? $customerResp['data']['data']
            ?? [];
        if (!is_array($customers) || $customers === []) {
            return ['ok' => true, 'items' => [], 'error' => null];
        }

        $customerId = (int) ($customers[0]['id'] ?? 0);
        if ($customerId <= 0) {
            return ['ok' => true, 'items' => [], 'error' => null];
        }

        $convResp = $this->request('GET', '/api/conversations', [
            'customerId' => $customerId,
            'sortField' => 'updatedAt',
            'sortOrder' => 'desc',
            'pageSize' => 25,
            'limit' => 25,
        ]);
        if (!$convResp['ok']) {
            return ['ok' => false, 'items' => [], 'error' => $convResp['error']];
        }

        $raw = $convResp['data']['_embedded']['conversations']
            ?? $convResp['data']['data']
            ?? [];
        if (!is_array($raw)) {
            return ['ok' => true, 'items' => [], 'error' => null];
        }

        $items = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ownerEmail = mb_strtolower(trim((string) ($row['_embedded']['customer']['email'] ?? $email)));
            if ($ownerEmail !== $email) {
                continue;
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'number' => (int) ($row['number'] ?? 0),
                'subject' => trim((string) ($row['subject'] ?? '')),
                'status' => trim((string) ($row['status'] ?? 'active')),
                'preview' => trim(strip_tags((string) ($row['preview'] ?? ''))),
                'updated_at' => (string) ($row['updatedAt'] ?? $row['createdAt'] ?? ''),
            ];
        }

        return ['ok' => true, 'items' => $items, 'error' => null];
    }

    /**
     * @return array{ok: bool, ticket: ?array<string, mixed>, error: ?string}
     */
    public function getConversationForEmail(int $conversationId, string $email): array
    {
        if (!$this->enabled || $conversationId <= 0) {
            return ['ok' => false, 'ticket' => null, 'error' => 'not_configured'];
        }

        $email = mb_strtolower(trim($email));
        $resp = $this->request('GET', '/api/conversations/' . $conversationId, ['embed' => 'threads']);
        if (!$resp['ok'] || !is_array($resp['data'])) {
            return ['ok' => false, 'ticket' => null, 'error' => $resp['error'] ?? 'not_found'];
        }

        $data = $resp['data'];
        $ownerEmail = mb_strtolower(trim((string) ($data['_embedded']['customer']['email'] ?? $data['customer']['email'] ?? '')));
        if ($ownerEmail === '' || $ownerEmail !== $email) {
            return ['ok' => false, 'ticket' => null, 'error' => 'forbidden'];
        }

        $threads = [];
        $rawThreads = $data['_embedded']['threads'] ?? [];
        if (is_array($rawThreads)) {
            foreach ($rawThreads as $thread) {
                if (!is_array($thread)) {
                    continue;
                }
                $type = (string) ($thread['type'] ?? '');
                // Nunca exponer notas internas ('note') ni eventos de línea ('lineitem').
                if (!in_array($type, ['customer', 'message'], true)) {
                    continue;
                }
                $body = trim(html_entity_decode(strip_tags((string) ($thread['body'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $author = $type === 'customer'
                    ? trim((string) ($thread['createdBy']['firstName'] ?? $email))
                    : trim((string) (($thread['createdBy']['firstName'] ?? '') . ' ' . ($thread['createdBy']['lastName'] ?? '')));
                $threads[] = [
                    'type' => $type,
                    'author' => $author !== '' ? $author : ($type === 'customer' ? $email : 'Soporte'),
                    'body' => $body,
                    'created_at' => (string) ($thread['createdAt'] ?? ''),
                ];
            }
        }

        return [
            'ok' => true,
            'ticket' => [
                'id' => (int) ($data['id'] ?? $conversationId),
                'number' => (int) ($data['number'] ?? 0),
                'subject' => trim((string) ($data['subject'] ?? '')),
                'status' => trim((string) ($data['status'] ?? 'active')),
                'updated_at' => (string) ($data['updatedAt'] ?? $data['createdAt'] ?? ''),
                'threads' => $threads,
            ],
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, id: ?int, number: ?int, error: ?string}
     */
    public function createConversation(string $email, string $fullName, string $subject, string $body): array
    {
        if (!$this->enabled) {
            return ['ok' => false, 'id' => null, 'number' => null, 'error' => 'not_configured'];
        }

        $email = trim($email);
        $firstName = trim(explode(' ', trim($fullName))[0] ?? '');
        if ($firstName === '') {
            $firstName = $email;
        }

        $payload = [
            'type' => 'email',
            'mailboxId' => $this->mailboxId,
            'subject' => $subject,
            'status' => 'active',
            'imported' => false,
            'customer' => [
                'email' => $email,
                'firstName' => $firstName,
            ],
            'threads' => [
                [
                    'type' => 'customer',
                    'text' => $body,
                    'customer' => [
                        'email' => $email,
                    ],
                ],
            ],
        ];

        $resp = $this->request('POST', '/api/conversations', [], $payload);
        if (!$resp['ok']) {
            return ['ok' => false, 'id' => null, 'number' => null, 'error' => $resp['error']];
        }

        return [
            'ok' => true,
            'id' => isset($resp['data']['id']) ? (int) $resp['data']['id'] : null,
            'number' => isset($resp['data']['number']) ? (int) $resp['data']['number'] : null,
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public function replyToConversation(int $conversationId, string $email, string $body): array
    {
        $check = $this->getConversationForEmail($conversationId, $email);
        if (!$check['ok']) {
            return ['ok' => false, 'error' => $check['error']];
        }

        $payload = [
            'type' => 'customer',
            'text' => $body,
            'customer' => [
                'email' => trim($email),
            ],
        ];

        $resp = $this->request('POST', '/api/conversations/' . $conversationId . '/threads', [], $payload);

        return ['ok' => $resp['ok'], 'error' => $resp['error']];
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $jsonBody
     * @return array{ok: bool, status: int, data: array<string, mixed>, error: ?string}
     */
    private function request(string $method, string $path, array $query = [], ?array $jsonBody = null): array
    {
        if (!class_exists(\OrigenSalud\Portal\Services\HttpClient::class)) {
            $root = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
            $file = $root . '/portal/Services/HttpClient.php';
            if (is_file($file)) {
                require_once $file;
            }
        }

        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Accept: application/json',
            'X-FreeScout-API-Key: ' . $this->apiKey,
        ];
        $body = null;
        if ($jsonBody !== null) {
            $headers[] = 'Content-Type: application/json';
            $encoded = json_encode($jsonBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $body = is_string($encoded) ? $encoded : '{}';
        }

        $response = HttpClient::request($method, $url, $headers, $body, 8);
        if (!$response['ok']) {
            $error = is_string($response['error'] ?? null) && $response['error'] !== ''
                ? $response['error']
                : 'http_' . (int) $response['status'];

            return [
                'ok' => false,
                'status' => $response['status'],
                'data' => [],
                'error' => $error,
            ];
        }

        if (trim($response['body']) === '') {
            return ['ok' => true, 'status' => $response['status'], 'data' => [], 'error' => null];
        }

        try {
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['ok' => false, 'status' => $response['status'], 'data' => [], 'error' => 'invalid_json'];
        }

        return [
            'ok' => true,
            'status' => $response['status'],
            'data' => is_array($decoded) ? $decoded : [],
            'error' => null,
        ];
    }
}
