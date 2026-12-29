<?php
/**
 * The numbered documents for a paid payment (schema/051): the payer's invoice
 * says what they were charged, the payee's statement what they earn after
 * commission.
 *
 * Owner: T.S.I. Peiris (payments core).
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/InvoiceModel.php';

final class InvoiceService
{
    /**
     * Call it in the transaction that confirms what was paid for.
     *
     * @param array<string,mixed> $payment a payments row
     * @return int the payer's invoice_id
     */
    public static function issueFor(array $payment): int
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Issue invoices in the transaction that confirms the payment.');
        }
        $paymentId = (int) $payment['payment_id'];
        $invoiceId = InvoiceModel::insert($paymentId, 'payer', (int) $payment['payer_id'], (string) $payment['amount_lkr']);
        InvoiceModel::insert($paymentId, 'payee', (int) $payment['payee_id'], (string) $payment['payee_earning_lkr']);
        return $invoiceId;
    }

    /**
     * The amounts above the total, which they always add up to. The payer never
     * sees the commission, and the payee never sees the deposit.
     *
     * @param array<string,mixed> $invoice an InvoiceModel::findIssuedTo row
     * @return array<int,array{label:string,amount_lkr:float}>
     */
    public static function lines(array $invoice): array
    {
        $base  = ['rental' => 'Rental fee', 'extension' => 'Rental extension', 'late_fee' => 'Late fee', 'job' => 'Job price'];
        $lines = [['label' => $base[$invoice['purpose']], 'amount_lkr' => (float) $invoice['base_amount_lkr']]];

        if ($invoice['audience'] === 'payee') {
            $lines[] = [
                'label'      => 'Equipify commission (' . (float) $invoice['commission_pct'] . '%)',
                'amount_lkr' => -(float) $invoice['commission_lkr'],
            ];
            return $lines;
        }
        if ((float) $invoice['delivery_fee_lkr'] > 0) {
            $lines[] = ['label' => 'Platform delivery', 'amount_lkr' => (float) $invoice['delivery_fee_lkr']];
        }
        if ((float) $invoice['deposit_lkr'] > 0) {
            $lines[] = ['label' => 'Refundable deposit', 'amount_lkr' => (float) $invoice['deposit_lkr']];
        }
        return $lines;
    }
}
