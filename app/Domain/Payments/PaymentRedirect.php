<?php

namespace App\Domain\Payments;

/**
 * Where the customer's browser goes to pay: the provider's hosted page or
 * the bank's 3D Secure page (the payment-3ds page's form: method, action
 * and hidden fields). reference is the provider's token for this attempt.
 */
final readonly class PaymentRedirect
{
    /**
     * @param  'GET'|'POST'  $method
     * @param  array<string, string>  $fields
     */
    public function __construct(
        public string $url,
        public string $method = 'GET',
        public array $fields = [],
        public ?string $reference = null,
    ) {}

    /** @return array{url: string, method: string, fields: array<string, string>} */
    public function toArray(): array
    {
        return ['url' => $this->url, 'method' => $this->method, 'fields' => $this->fields];
    }

    /** @param  array{url?: mixed, method?: mixed, fields?: mixed}  $data */
    public static function fromArray(array $data): self
    {
        $method = strtoupper((string) ($data['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET';
        $fields = is_array($data['fields'] ?? null) ? array_map('strval', $data['fields']) : [];

        return new self((string) ($data['url'] ?? ''), $method, $fields);
    }
}
