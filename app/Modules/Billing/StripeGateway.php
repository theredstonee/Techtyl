<?php
namespace Pterodactyl\BlueprintFramework\Extensions\{identifier}\Modules\Billing;

interface StripeGateway
{
    public function ping(): array;

    // POST /v1/customers
    public function createCustomer(array $params, string $idempotencyKey): array;

    // POST /v1/checkout/sessions
    public function createCheckoutSession(array $params, string $idempotencyKey): array;

    // POST /v1/billing_portal/sessions
    public function createPortalSession(string $customerId, string $returnUrl): array;

    // POST /v1/subscriptions/:id
    public function updateSubscription(string $subscriptionId, array $params, string $idempotencyKey): array;

    public function cancelSubscription(string $subscriptionId, string $idempotencyKey): array;
}
