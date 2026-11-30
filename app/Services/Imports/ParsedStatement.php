<?php

namespace App\Services\Imports;

final class ParsedStatement
{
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
     * Currencies the rows carry, most rows first. Empty when the file has no currency column.
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        $counts = [];

        foreach ($this->transactions as $transaction) {
            if ($transaction->currency !== null && $transaction->currency !== '') {
                $code = strtoupper($transaction->currency);
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }

        arsort($counts);

        return array_map('strval', array_keys($counts));
    }

    /**
     * True when rows in more than one currency should go to one account each.
     */
    public function isMultiCurrency(): bool
    {
        return count($this->currencies()) > 1;
    }

    /**
     * Only the rows in one currency, with the balance worked out from those rows alone
     * (a running balance column is per currency in a multi-currency file).
     */
    public function forCurrency(string $currency): self
    {
        if (! $this->isMultiCurrency()) {
            return $this;
        }

        $currency = strtoupper($currency);

        return (new self(
            format: $this->format,
            formatLabel: $this->formatLabel,
            bank: $this->bank,
            transactions: array_values(array_filter(
                $this->transactions,
                fn (ParsedTransaction $transaction): bool => $transaction->currency === null || strtoupper($transaction->currency) === $currency,
            )),
            accountHint: $this->accountHint,
            currency: $currency,
            warnings: $this->warnings,
            needsMapping: $this->needsMapping,
            columns: $this->columns,
            sampleRows: $this->sampleRows,
            mapping: $this->mapping,
            layoutSignature: $this->layoutSignature,
            fileDateTo: max(array_map(fn (ParsedTransaction $transaction): string => $transaction->date, $this->transactions)),
        ))->withBalanceFromRunningTotals();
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
            closingBalance: $latest->balanceAfter,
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
