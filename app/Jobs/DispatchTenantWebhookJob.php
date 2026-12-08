<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domains\Ledger\Models\Tenant;
use App\Domains\Ledger\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Throwable;

class DispatchTenantWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [5, 30, 120, 600, 3600];

    public function __construct(
        public string $tenantId,
        public string $event,
        public array $payload
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(): void
    {
        $tenant = Tenant::find($this->tenantId);

        if (! $tenant || ! $tenant->webhook_url) {
            return;
        }

        $jsonPayload = json_encode($this->payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $jsonPayload, $tenant->webhook_secret ?? 'secret');

        $delivery = WebhookDelivery::create([
            'tenant_id' => $tenant->id,
            'event' => $this->event,
            'target_url' => $tenant->webhook_url,
            'payload' => $this->payload,
            'signature' => $signature,
            'status' => 'pending',
            'attempts' => $this->attempts(),
        ]);

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Quorum-Signature' => $signature,
                    'X-Quorum-Event' => $this->event,
                    'X-Quorum-Delivery-Id' => $delivery->id,
                ])
                ->withOptions(['allow_redirects' => false])
                ->withBody($jsonPayload, 'application/json')
                ->post($tenant->webhook_url);

            $delivery->update([
                'status' => $response->successful() ? 'success' : 'failed',
                'response_code' => $response->status(),
                'attempts' => $this->attempts(),
                'delivered_at' => $response->successful() ? now() : null,
                'last_error' => $response->successful() ? null : $response->body(),
            ]);

            if (! $response->successful()) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 60);
            }
        } catch (Throwable $e) {
            $delivery->update([
                'status' => 'failed',
                'attempts' => $this->attempts(),
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
