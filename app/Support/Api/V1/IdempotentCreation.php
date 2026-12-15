<?php

namespace App\Support\Api\V1;

use App\Models\ApiIdempotencyKey;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Persist the new resource ID in the same transaction as the write. A retry
 * must still pass authorization and read current data through the controller.
 */
final readonly class IdempotentCreation
{
    public function __construct(
        private string $key,
        private string $actor,
        private string $scope,
        private string $hash,
    ) {}

    /**
     * @template T of Model
     * @param  Closure(): T  $create
     * @param  Closure(int): T  $restore
     * @return T
     */
    public static function run(Request $request, Closure $create, Closure $restore): Model
    {
        $attempt = $request->attributes->get(self::class);
        if (! $attempt instanceof self) {
            return DB::transaction($create);
        }

        return DB::transaction(function () use ($request, $attempt, $create, $restore) {
            $receipt = ApiIdempotencyKey::query()->lockForUpdate()->createOrFirst([
                'key' => $attempt->key,
                'actor_key' => $attempt->actor,
                'scope' => $attempt->scope,
            ], ['request_hash' => $attempt->hash, 'expires_at' => now()->addDay()]);

            if ($receipt->wasRecentlyCreated) {
                $model = $create();
                $receipt->update([
                    'response_payload' => ['data' => ['id' => $model->getKey()]],
                    'response_status' => 201,
                    'completed_at' => now(),
                ]);

                return $model;
            }

            if (! hash_equals($receipt->request_hash, $attempt->hash)) {
                throw new HttpResponseException(ApiErrorResponse::conflict(
                    $request, 'idempotency_payload_conflict', __('server.idempotency.payload_conflict'),
                ));
            }

            // Existing records may still come from the older response cache.
            $id = $receipt->response_payload['data']['id'] ?? null;
            if (! $receipt->completed_at || ! $id) {
                throw new HttpResponseException(ApiErrorResponse::conflict(
                    $request, 'idempotency_request_processing', __('server.idempotency.processing'),
                    ['retry_after_seconds' => 2], ['Retry-After' => '2'],
                ));
            }

            return $restore((int) $id);
        }, 3);
    }
}
