<?php

namespace App\Services\Imports;

use Illuminate\Support\Str;

final class ParsedStatement
{
    private string|false|null $mainProduct = false;

    /**
     * @param  list<ParsedTransaction>  $transactions
     * @param  list<string>  $warnings
     * @param  list<string>  $columns  Header cells, for the column-mapping form.
     * @param  list<list<string>>  $sampleRows  First data rows, for the column-mapping form.
     * @param  array<string, mixed>|null  $mapping  Column mapping used (generic CSV only).
     */
    public function __construct(
        public readonly string $format,
        public readonly string $formatLabel,
        public readonly ?string $bank = null,
        public readonly array $transactions = [],
        public readonly ?string $accountHint = null,
        public readonly ?string $currency = null,
        public readonly ?float $closingBalance = null,
        public readonly ?float $availableBalance = null,
        public readonly ?string $balanceDate = null,
        public readonly array $warnings = [],
        public readonly bool $needsMapping = false,
        public readonly array $columns = [],
        public readonly array $sampleRows = [],
        public readonly ?array $mapping = null,
        public readonly ?string $layoutSignature = null,
        /** Last day of the whole file, when this is one currency's part of a bigger file. */
        public readonly ?string $fileDateTo = null,
    ) {}

    /**
     * The accounts a file holds, most rows first: one per currency, and one per extra
     * product (a Revolut "Savings" account next to "Current") in that currency.
     *
     * @return list<array{key: string, currency: string, product: string|null}>
     */
    public function parts(): array
    {
        $counts = [];
        $parts = [];

        foreach ($this->transactions as $transaction) {
            $part = $this->partOf($transaction);
            $counts[$part['key']] = ($counts[$part['key']] ?? 0) + 1;
            $parts[$part['key']] ??= $part;
        }

        arsort($counts);

        return array_values(array_map(fn (string|int $key): array => $parts[(string) $key], array_keys($counts)));
    }

    /**
     * True when the rows belong to more than one account (several currencies or products).
     */
    public function isMultiPart(): bool
    {
        return count($this->parts()) > 1;
    }

    /**
     * The key of the main product's part in a currency, e.g. "EUR".
     */
    public static function currencyKey(string $currency): string
    {
        return strtoupper($currency);
    }

    /**
     * Only one account's rows, with the balance worked out from those rows alone (a
     * running balance column is per account in a multi-account file).
     */
    public function forPart(string $key): self
    {
        if (! $this->isMultiPart()) {
            return $this;
        }

        $part = collect($this->parts())->firstWhere('key', $key);

        return (new self(
            format: $this->format,
            formatLabel: $this->formatLabel,
            bank: $this->bank,
            transactions: array_values(array_filter(
                $this->transactions,
                fn (ParsedTransaction $transaction): bool => $this->partOf($transaction)['key'] === $key,
            )),
            accountHint: $this->accountHint,
            currency: $part['currency'] ?? strtoupper(explode('-', $key)[0]),
            warnings: $this->warnings,
            needsMapping: $this->needsMapping,
            columns: $this->columns,
            sampleRows: $this->sampleRows,
            mapping: $this->mapping,
            layoutSignature: $this->layoutSignature,
            fileDateTo: max(array_map(fn (ParsedTransaction $transaction): string => $transaction->date, $this->transactions)),
        ))->withBalanceFromRunningTotals();
    }

    /**
     * @return array{key: string, currency: string, product: string|null}
     */
    private function partOf(ParsedTransaction $transaction): array
    {
        $currency = strtoupper((string) ($transaction->currency ?: $this->currency ?: 'GBP'));
        $product = $transaction->product !== null && $transaction->product !== $this->mainProduct() ? $transaction->product : null;

        return [
            'key' => $product === null ? $currency : $currency.'-'.Str::slug($product),
            'currency' => $currency,
            'product' => $product,
        ];
    }

    /**
     * The everyday account's product: "Current" in a Revolut file, else the most common.
     */
    private function mainProduct(): ?string
    {
        if ($this->mainProduct === false) {
            $counts = [];

            foreach ($this->transactions as $transaction) {
                if ($transaction->product !== null) {
                    $counts[$transaction->product] = ($counts[$transaction->product] ?? 0) + 1;
                }
            }

            arsort($counts);
            // Revolut's everyday account is "Current", even in a file mostly about savings.
            $this->mainProduct = isset($counts['Current']) ? 'Current' : ($counts === [] ? null : (string) array_key_first($counts));
        }

        return $this->mainProduct;
    }

    /**
     * Revolut's running balance leaves out payments still pending, while the balance its
     * app shows has already taken them off. Other banks' files count them already.
     */
    private function pendingTotal(): float
    {
        if ($this->format !== 'revolut') {
            return 0.0;
        }

        return array_sum(array_map(
            fn (ParsedTransaction $transaction): float => $transaction->pending && ! $transaction->cancelled ? $transaction->amount : 0.0,
            $this->transactions,
        ));
    }

    public function withBalanceFromRunningTotals(): self
    {
        if ($this->closingBalance !== null) {
            return $this;
        }

        $withBalance = array_values(array_filter(
            $this->transactions,
            fn (ParsedTransaction $transaction): bool => $transaction->balanceAfter !== null && ! $transaction->pending,
        ));

        if ($withBalance === []) {
            return $this;
        }

        // Files are either oldest-first or newest-first; on equal dates the row that comes
        // last in reading order (oldest-first) or first (newest-first) is the latest.
        $first = $withBalance[0];
        $last = $withBalance[count($withBalance) - 1];
        $oldestFirst = ($first->sortKey ?? $first->date) <= ($last->sortKey ?? $last->date);
        $latest = $oldestFirst ? $last : $first;

        foreach ($withBalance as $transaction) {
            if (($transaction->sortKey ?? $transaction->date) > ($latest->sortKey ?? $latest->date)) {
                $latest = $transaction;
            }
        }

        return new self(
            format: $this->format,
            formatLabel: $this->formatLabel,
            bank: $this->bank,
            transactions: $this->transactions,
            accountHint: $this->accountHint,
            currency: $this->currency,
            closingBalance: round($latest->balanceAfter + $this->pendingTotal(), 2),
            availableBalance: $this->availableBalance,
            balanceDate: $latest->date,
            warnings: $this->warnings,
            needsMapping: $this->needsMapping,
            columns: $this->columns,
            sampleRows: $this->sampleRows,
            mapping: $this->mapping,
            layoutSignature: $this->layoutSignature,
            fileDateTo: $this->fileDateTo,
        );
    }
}
