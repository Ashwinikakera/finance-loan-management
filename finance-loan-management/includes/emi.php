<?php

declare(strict_types=1);

function build_emi_schedule(float $principal, int $tenure, float $interestRate, string $interestPeriod, string $interestType, string $firstDueDate): array
{
    $schedule = [];
    $balance = $principal;
    $monthlyRate = $interestPeriod === 'Monthly' ? $interestRate / 100 : $interestRate / 12 / 100;
    $dueDate = new DateTimeImmutable($firstDueDate);

    if ($interestType === 'Flat') {
        $totalInterest = $principal * $monthlyRate * $tenure;
        $emi = ($principal + $totalInterest) / $tenure;
        $principalPart = $principal / $tenure;
        $interestPart = $totalInterest / $tenure;

        for ($i = 1; $i <= $tenure; $i++) {
            $balance = max(0, $balance - $principalPart);
            $schedule[] = [
                'installment_no' => $i,
                'due_date' => $dueDate->modify('+' . ($i - 1) . ' month')->format('Y-m-d'),
                'amount' => round($emi, 2),
                'principal_part' => round($principalPart, 2),
                'interest_part' => round($interestPart, 2),
                'balance_after' => round($balance, 2),
            ];
        }

        return $schedule;
    }

    $emi = $monthlyRate > 0
        ? ($principal * $monthlyRate * pow(1 + $monthlyRate, $tenure)) / (pow(1 + $monthlyRate, $tenure) - 1)
        : $principal / $tenure;

    for ($i = 1; $i <= $tenure; $i++) {
        $interestPart = $balance * $monthlyRate;
        $principalPart = $emi - $interestPart;
        if ($i === $tenure) {
            $principalPart = $balance;
            $emi = $principalPart + $interestPart;
        }

        $balance = max(0, $balance - $principalPart);
        $schedule[] = [
            'installment_no' => $i,
            'due_date' => $dueDate->modify('+' . ($i - 1) . ' month')->format('Y-m-d'),
            'amount' => round($emi, 2),
            'principal_part' => round($principalPart, 2),
            'interest_part' => round($interestPart, 2),
            'balance_after' => round($balance, 2),
        ];
    }

    return $schedule;
}

function generate_schedule_for_loan(int $loanId, string $firstDueDate): void
{
    $loan = fetch_one('SELECT * FROM loans WHERE id = ?', [$loanId]);
    if (!$loan) {
        throw new RuntimeException('Loan not found.');
    }

    $existing = fetch_one('SELECT COUNT(*) AS total FROM emi_schedules WHERE loan_id = ?', [$loanId]);
    if ((int) $existing['total'] > 0) {
        return;
    }

    $schedule = build_emi_schedule(
        (float) $loan['amount'],
        (int) $loan['tenure'],
        (float) $loan['interest_rate'],
        $loan['interest_period'] ?? 'Yearly',
        $loan['interest_type'],
        $firstDueDate
    );

    $stmt = db()->prepare(
        'INSERT INTO emi_schedules
        (loan_id, installment_no, due_date, amount, principal_part, interest_part, balance_after)
        VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($schedule as $emi) {
        $stmt->execute([
            $loanId,
            $emi['installment_no'],
            $emi['due_date'],
            $emi['amount'],
            $emi['principal_part'],
            $emi['interest_part'],
            $emi['balance_after'],
        ]);
    }
}
