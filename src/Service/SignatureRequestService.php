<?php

declare(strict_types=1);

namespace Esigner\Service;

use Esigner\HttpClient;

/**
 * Signature requests. Params and responses are the API's own (see the docs): `documentId`,
 * `signers`, and optionally `useSubscription`, `paymentMethod`, `signingEids`, `returnUrl`,
 * `notifySigners`, `notifySender`, `copyEmails`, `deadlineDays`, `password`, `sealFooter`, …
 */
final class SignatureRequestService
{
    /** @internal */
    public function __construct(private readonly HttpClient $http, private readonly DocumentService $documents)
    {
    }

    /**
     * Send an uploaded document for signing.
     *
     * @param array<string, mixed> $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array<string, mixed> The signature request: `id`, `status`, `signers` (each with
     *         `sign_url`), `signing_eids`, `return_url`, `payment`, …
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->http->request('POST', '/signature_requests', json: $params, opts: $opts);
    }

    /**
     * Upload and send in one call. $params are create()'s plus `ownerEmail` (and `templateSlug`).
     *
     * @param string|array<mixed> $files As DocumentService::upload().
     * @param array<string, mixed> $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array<string, mixed>
     */
    public function createWithFiles(string|array $files, array $params, array $opts = []): array
    {
        $upload = ['ownerEmail' => $params['ownerEmail'] ?? null];
        if (isset($params['templateSlug'])) {
            $upload['templateSlug'] = $params['templateSlug'];
        }
        unset($params['ownerEmail'], $params['templateSlug']);
        $doc = $this->documents->upload($files, $upload, isset($opts['timeout']) ? ['timeout' => $opts['timeout']] : []);
        return $this->create(['documentId' => $doc['id']] + $params, $opts);
    }

    /** @return array<string, mixed> */
    public function retrieve(string $id): array
    {
        return $this->http->request('GET', '/signature_requests/' . rawurlencode($id));
    }

    /**
     * Stop a request before anyone has signed; whatever it drew (quota, payment) comes back.
     *
     * @param array{reason?: string} $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array{signature_request: array<string, mixed>, already_cancelled: bool, released_signatures: int, refunded_ore: int, returned_to_balance_ore: int}
     */
    public function cancel(string $id, array $params = [], array $opts = []): array
    {
        return $this->http->request('POST', '/signature_requests/' . rawurlencode($id) . '/cancel', json: $params ?: new \stdClass(), opts: $opts);
    }

    /**
     * Permanently delete a finished request's PDFs from esigner, once you have stored your own copy.
     * The request itself stays readable, with `files_deleted_at` set. An open request is refused
     * (409 `active_signing`): cancel it first. Calling it again returns `already_deleted: true`.
     *
     * @param array{timeout?: int} $opts
     * @return array{id: string, deleted: bool, already_deleted: bool, files_deleted_at: string}
     */
    public function delete(string $id, array $opts = []): array
    {
        return $this->http->request('DELETE', '/signature_requests/' . rawurlencode($id), opts: $opts);
    }

    /**
     * Pause a request so nobody can sign or download it, without cancelling it.
     *
     * @param array{reason?: string} $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array{signature_request: array<string, mixed>}
     */
    public function lock(string $id, array $params = [], array $opts = []): array
    {
        return $this->http->request('POST', '/signature_requests/' . rawurlencode($id) . '/lock', json: $params ?: new \stdClass(), opts: $opts);
    }

    /**
     * Lift a lock (yours or an administrator's); the same signing links work again.
     *
     * @param array{reason?: string} $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array{signature_request: array<string, mixed>}
     */
    public function unlock(string $id, array $params = [], array $opts = []): array
    {
        return $this->http->request('POST', '/signature_requests/' . rawurlencode($id) . '/unlock', json: $params ?: new \stdClass(), opts: $opts);
    }

    /**
     * Give the signers more time: move an `in_progress` request's deadline later. Send exactly one
     * of `days` (from now) or `expires_at` (an ISO 8601 moment, or a DateTimeInterface). Later only,
     * at most 90 days from now; the signing links stay the same.
     *
     * @param array{days?: int, expires_at?: string|\DateTimeInterface} $params
     * @param array{idempotency_key?: string, timeout?: int} $opts
     * @return array{signature_request: array<string, mixed>, previous_expires_at: string, unchanged: bool}
     */
    public function extendDeadline(string $id, array $params, array $opts = []): array
    {
        if (($params['expires_at'] ?? null) instanceof \DateTimeInterface) {
            $params['expires_at'] = $params['expires_at']->format(\DateTimeInterface::RFC3339);
        }
        return $this->http->request('POST', '/signature_requests/' . rawurlencode($id) . '/deadline', json: $params, opts: $opts);
    }

    /**
     * The signed PDF(s) of a completed request, with their positions.
     *
     * @return array{data: list<array<string, mixed>>, download_expires_at: ?string}
     */
    public function listSignedDocuments(string $id): array
    {
        return $this->http->request('GET', '/signature_requests/' . rawurlencode($id) . '/signed_documents');
    }

    /** The signed PDF's bytes. Position 0 is the merged document (or the first of several). */
    public function downloadSignedDocument(string $id, int $position = 0): string
    {
        return $this->http->request('GET', '/signature_requests/' . rawurlencode($id) . "/signed_documents/{$position}", raw: true);
    }
}
