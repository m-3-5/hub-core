<?php

namespace App\Support\Operatore;

use Illuminate\Http\JsonResponse;

/** Risposte JSON dell'API operatore: errori sempre come {error: {code, message, details, request_id}}. */
class Risposta
{
    public static function requestId(): string
    {
        return (string) (request()->attributes->get('operatore_request_id') ?? '');
    }

    /** @param  array<string, mixed>  $details */
    public static function errore(string $code, string $message, int $status, array $details = [], array $headers = []): JsonResponse
    {
        return response()->json(['error' => [
            'code' => $code,
            'message' => $message,
            'details' => (object) $details,
            'request_id' => self::requestId(),
        ]], $status, $headers, JSON_UNESCAPED_UNICODE);
    }

    public static function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE);
    }

    /** Date sempre ISO 8601 con fuso orario. */
    public static function data(?\DateTimeInterface $d): ?string
    {
        return $d?->format(DATE_ATOM);
    }
}
