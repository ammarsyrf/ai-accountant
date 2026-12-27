<?php

declare(strict_types=1);

namespace App\Domains\Ingestion\Parsers;

use App\Domains\AI\DTOs\AiExtractionResponse;

/**
 * Result of a template parse, expressed in the extraction payload shape so it
 * flows through the existing validator and reconciliation unchanged.
 */
final readonly class ParsedTransaction
{
    public function __construct(
        public string $amount,
        public string $currency,
        public ?string $merchant,
        public ?string $occurredAt,
        public ?string $last4 = null,
        public string $direction = 'debit',
        public ?string $reference = null,
        public ?string $description = null,
        public ?string $paymentMethod = null,
        public float $confidence = 1.0,
        public ?string $transactionType = null,
        public ?string $suggestedCategory = null,
        public ?string $feeAmount = null,
        public ?string $paymentStatus = null,
        public array $lineItems = [],
    ) {}

    public function toExtractionResponse(string $parserClass, int $parserVersion): AiExtractionResponse
    {
        $transactionType = $this->transactionType ?? ($this->direction === 'credit' ? 'income' : 'expense');
        $paymentStatus = $this->paymentStatus ?? match ($this->direction) {
            'credit' => 'refunded',
            default => 'paid',
        };

        return new AiExtractionResponse(
            provider: 'template',
            model: $this->parserLabel($parserClass, $parserVersion),
            rawPayload: [
                'transaction_type' => $transactionType,
                'direction' => $this->direction,
                'merchant' => $this->merchant,
                'transaction_date' => $this->occurredAt,
                'amount' => $this->amount,
                'currency' => $this->currency,
                'description' => $this->description ?? $this->merchant,
                'payment_status' => $paymentStatus,
                'payment_method' => $this->last4 !== null ? 'card -'.$this->last4 : $this->paymentMethod,
                'reference' => $this->reference,
                'tax_amount' => null,
                'fee_amount' => $this->feeAmount,
                'suggested_category' => $this->suggestedCategory,
                'confidence' => round($this->confidence, 4),
                'line_items' => $this->lineItems,
            ],
        );
    }

    private function parserLabel(string $parserClass, int $parserVersion): string
    {
        $short = substr((string) strrchr($parserClass, '\\'), 1);

        return 'template:'.($short !== '' ? $short : $parserClass).':v'.$parserVersion;
    }
}
