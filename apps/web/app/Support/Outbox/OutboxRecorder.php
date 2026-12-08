<?php

namespace App\Support\Outbox;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OutboxRecorder
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $eventType,
        string $aggregateType,
        string $aggregatePublicId,
        array $payload,
        ?string $actorPublicId = null,
        ?string $correlationId = null,
        int $schemaVersion = 1,
    ): string {
        $eventId = (string) Str::ulid();
        $resolvedCorrelation = $correlationId
            ?? (app()->bound('request') ? (request()->attributes->get('request_id') ?? (string) Str::uuid()) : (string) Str::uuid());

        DB::table('outbox_events')->insert([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'schema_version' => $schemaVersion,
            'aggregate_type' => $aggregateType,
            'aggregate_public_id' => $aggregatePublicId,
            'actor_public_id' => $actorPublicId,
            'correlation_id' => $resolvedCorrelation,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now()->utc(),
            'created_at' => now()->utc(),
        ]);

        return $eventId;
    }
}
